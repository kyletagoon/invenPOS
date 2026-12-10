<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Models\Category;
use App\Models\Exchange;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\VoidLog;
use App\Services\CashService;
use App\Services\CheckoutService;
use App\Services\PricingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PosController extends Controller
{
    private const CATALOG_PAGE_SIZE = 40;

    public function index(PricingService $pricing)
    {
        $page = Product::available()->where('p_quantity', '>', 0)->with('category')->orderBy('p_name')->orderBy('id')
            ->simplePaginate(self::CATALOG_PAGE_SIZE);
        $eventPrices = $pricing->priceMap($page->getCollection());
        $products = $this->catalogProducts($page->getCollection());
        $hasMoreProducts = $page->hasMorePages();
        $categories = Category::current()->orderBy('category_name')->get(['id', 'category_name']);

        return view('pos.index', compact('products', 'categories', 'eventPrices', 'hasMoreProducts'));
    }

    public function catalog(Request $request, PricingService $pricing)
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'exact' => ['nullable', 'boolean'],
        ]);
        $term = trim($data['q'] ?? '');
        $query = Product::available()->with('category');
        if ($request->boolean('exact')) {
            if ($term === '') {
                return response()->json(['products' => [], 'eventPrices' => [], 'hasMore' => false]);
            }
            $query->where(fn ($q) => $q->where('sku', $term)->orWhere('barcode', $term));
        } elseif ($term !== '') {
            $query->where(fn ($q) => $q->where('p_name', 'like', "%{$term}%")
                ->orWhere('sku', 'like', "%{$term}%")->orWhere('barcode', 'like', "%{$term}%"));
        }
        if (! $request->boolean('exact')) {
            $query->where('p_quantity', '>', 0);
        }
        $query->when($data['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id));
        $page = $query->orderBy('p_name')->orderBy('id')->simplePaginate(self::CATALOG_PAGE_SIZE);

        return response()->json([
            'products' => $this->catalogProducts($page->getCollection()),
            'eventPrices' => $pricing->priceMap($page->getCollection()),
            'hasMore' => $page->hasMorePages(),
        ]);
    }

    private function catalogProducts($products)
    {
        return $products->map(fn ($p) => [
            'id' => $p->id, 'p_name' => $p->p_name, 'sku' => $p->sku, 'barcode' => $p->barcode,
            'category_id' => $p->category_id, 'category_name' => $p->category?->category_name ?? 'Uncategorized',
            'selling_price' => (float) $p->selling_price, 'p_quantity' => (int) $p->p_quantity,
            'image_url' => $p->image_url,
        ])->values();
    }

    public function search(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json([]);
        }

        $exact = Product::available()
            ->where(fn ($w) => $w->where('barcode', $q)->orWhere('sku', $q))
            ->limit(10)->get();

        $products = $exact->isNotEmpty()
            ? $exact
            : Product::available()
                ->where(fn ($w) => $w->where('p_name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%"))
                ->orderBy('p_name')
                ->limit(10)
                ->get();

        return response()->json($products->map(fn ($p) => [
            'id' => $p->id,
            'p_name' => $p->p_name,
            'sku' => $p->sku,
            'selling_price' => (float) $p->selling_price,
            'p_quantity' => (int) $p->p_quantity,
        ])->values());
    }

    public function store(CheckoutRequest $request, CheckoutService $checkout)
    {
        $sale = $checkout->checkout($request->user(), $request->validated());

        return response()->json([
            'receipt_no' => $sale->receipt_no,
            'total' => $sale->total,
            'receipt_url' => route('pos.receipt', ['sale' => $sale, 'change' => (float) $sale->cash_change]),
        ]);
    }

    public function void(Request $request, Sale $sale)
    {
        abort_unless($request->user()?->hasRole('admin'), 403);
        $validated = $request->validate(['void_reason' => ['required', 'string', 'max:255']]);
        DB::transaction(function () use ($sale, $validated, $request) {
            // Coordinate cash-reducing voids with expense approvals and remittances.
            DB::table('cash_drawer_locks')->where('id', 1)->update(['id' => 1]);
            $sale = Sale::with('items')->lockForUpdate()->findOrFail($sale->id);
            if ($sale->status !== Sale::STATUS_COMPLETED) {
                throw ValidationException::withMessages(['void_reason' => 'Only a completed sale can be voided, once.']);
            }
            if (Exchange::where('sale_id', $sale->id)->exists()) {
                throw ValidationException::withMessages(['void_reason' => 'This receipt already has exchanges. It cannot be voided without reviewing those stock movements.']);
            }
            if ($sale->created_at->isToday()) {
                $cashPaid = (float) $sale->payments()->where('m_payment', 'cash')->sum('amount');
                if ($cashPaid > 0 && $cashPaid > app(CashService::class)->figures(today())['on_hand'] + 0.009) {
                    throw ValidationException::withMessages(['void_reason' => 'Insufficient cash in the drawer to reverse this cash sale.']);
                }
            }
            $products = Product::whereIn('id', $sale->items->pluck('product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($sale->items as $item) {
                $product = $products->get($item->product_id);
                if (! $product) {
                    continue;
                }
                $product->update(['p_quantity' => $product->p_quantity + $item->quantity]);
                StockMovement::create(['product_id' => $product->id, 'user_id' => $request->user()->id,
                    'movement_type' => 'return', 'quantity_change' => $item->quantity,
                    'reference' => $sale->receipt_no, 'notes' => 'Voided sale: '.$validated['void_reason']]);
            }
            $sale->update(['status' => Sale::STATUS_VOIDED, 'void_reason' => $validated['void_reason']]);
            VoidLog::create(['user_id' => $request->user()->id, 'p_name' => 'Sale '.$sale->receipt_no,
                'quantity' => $sale->items->sum('quantity'), 'amount' => $sale->total, 'reason' => $validated['void_reason']]);
        });

        return back()->with('success', 'Sale voided. Stock was restored and the reason recorded.');
    }

    public function receipt(Request $request, Sale $sale)
    {
        $user = $request->user();
        $authorizedLookup = $request->hasValidSignature()
            && (string) $request->query('viewer') === (string) $user->id;
        abort_unless($user->hasRole('admin') || $sale->user_id === $user->id || $authorizedLookup, 403);
        $sale->load('items', 'payments.receiptEvidence', 'cashier');
        $change = (float) $sale->cash_change;

        return view('pos.receipt', compact('sale', 'change'));
    }
}
