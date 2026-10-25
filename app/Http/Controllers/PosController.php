<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Http\Requests\VoidItemRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\VoidLog;
use App\Services\CheckoutService;
use Illuminate\Http\Request;

class PosController extends Controller
{
    public function index()
    {
        $products = Product::where('is_active', true)
            ->orderBy('p_name')
            ->get()
            ->map(fn ($p) => [
                'id'            => $p->id,
                'p_name'        => $p->p_name,
                'sku'           => $p->sku,
                'barcode'       => $p->barcode,
                'category_id'   => $p->category_id,
                'selling_price' => (float) $p->selling_price,
                'p_quantity'    => (int) $p->p_quantity,
                'image_url'     => $p->image_url,
            ])->values();

        $categories = Category::orderBy('category_name')->get(['id', 'category_name']);

        return view('pos.index', compact('products', 'categories'));
    }

    // Kept for quick lookups by name, SKU or barcode.
    public function search(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json([]);
        }

        $exact = Product::where('is_active', true)
            ->where(fn ($w) => $w->where('barcode', $q)->orWhere('sku', $q))
            ->get();

        $products = $exact->isNotEmpty()
            ? $exact
            : Product::where('is_active', true)
                ->where(fn ($w) => $w->where('p_name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%"))
                ->orderBy('p_name')
                ->limit(10)
                ->get();

        return response()->json($products->map(fn ($p) => [
            'id'            => $p->id,
            'p_name'        => $p->p_name,
            'sku'           => $p->sku,
            'selling_price' => (float) $p->selling_price,
            'p_quantity'    => (int) $p->p_quantity,
        ])->values());
    }

    public function store(CheckoutRequest $request, CheckoutService $checkout)
    {
        $sale = $checkout->checkout($request->user(), $request->validated());

        $tendered = round(collect($request->validated('payments'))->sum('amount'), 2);
        $change   = max(0, round($tendered - (float) $sale->total, 2));

        return response()->json([
            'receipt_no'  => $sale->receipt_no,
            'total'       => $sale->total,
            'receipt_url' => route('pos.receipt', ['sale' => $sale, 'change' => $change]),
        ]);
    }

    // Records an item the cashier removed from the cart, for the admin to review.
    public function void(VoidItemRequest $request)
    {
        $data    = $request->validated();
        $product = Product::findOrFail($data['product_id']);

        VoidLog::create([
            'product_id' => $product->id,
            'user_id'    => $request->user()->id,
            'p_name'     => $product->p_name,
            'quantity'   => $data['quantity'],
            'amount'     => $data['amount'],
            'reason'     => $data['reason'] ?? null,
        ]);

        return response()->json(['ok' => true]);
    }

    public function receipt(Request $request, Sale $sale)
    {
        $sale->load('items', 'payments', 'cashier');
        $change = (float) $request->query('change', 0);

        return view('pos.receipt', compact('sale', 'change'));
    }
}