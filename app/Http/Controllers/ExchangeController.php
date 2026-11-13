<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExchangeRequest;
use App\Models\Category;
use App\Models\Exchange;
use App\Models\ExchangeItem;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ExchangeService;
use App\Services\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ExchangeController extends Controller
{
    public function index(Request $request, ExchangeService $exchanges, PricingService $pricing): View
    {
        /** @var User $user */
        $user = Auth::user();

        $sale = null;
        $lines = [];
        $error = null;

        $receipt = strtoupper(trim((string) $request->query('receipt', '')));
        if ($receipt !== '' && ctype_digit($receipt)) {
            $receipt = 'R-'.str_pad($receipt, 6, '0', STR_PAD_LEFT);
        }

        if ($receipt !== '') {
            $sale = Sale::with('items', 'cashier')->where('receipt_no', $receipt)->first();

            if (! $sale) {
                $error = 'No receipt found with that number.';
            } elseif ($msg = $exchanges->blockReason($sale, $user)) {
                $error = $msg;
                $sale = null;
            } else {
                $lines = $exchanges->returnableLines($sale);
                if (count($lines) === 0) {
                    $error = 'Nothing is left to exchange on this receipt.';
                    $sale = null;
                }
            }
        }

        $events = $sale ? $pricing->running() : [];

        $products = $sale
            ? Product::where('is_active', true)->where('p_quantity', '>', 0)->orderBy('p_name')->get()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->p_name,
                    'sku' => $p->sku,
                    'barcode' => $p->barcode,
                    'category' => $p->category_id,
                    'image' => $p->image_url,
                    'price' => (float) $pricing->effective($p, $events)['price'],
                    'stock' => (int) $p->p_quantity,
                ])->values()
            : collect();

        $categories = $sale ? Category::orderBy('category_name')->get(['id', 'category_name']) : collect();

        $recent = Exchange::with('sale', 'user')
            ->when(! $user->hasRole('admin'), fn ($q) => $q->where('user_id', $user->id))
            ->latest('created_at')
            ->limit(15)
            ->get();

        return view('exchange.index', compact('sale', 'lines', 'error', 'receipt', 'products', 'categories', 'recent'));
    }

    public function store(ExchangeRequest $request, ExchangeService $exchanges): RedirectResponse
    {
        $original = Sale::findOrFail($request->input('original_sale_id'));

        $exchange = $exchanges->process(
            $request->user(),
            $original,
            $request->input('returns', []),
            $request->input('items', []),
            $request->input('reason'),
        );

        $memo_url = route('exchange.memo', $exchange->id);

        // REDIRECT BACK TO EXCHANGE INDEX AND FLASH THE MEMO URL FOR SILENT PRINTING
        return redirect()->route('exchange.index')->with([
            'success' => 'Exchange completed. No new receipt was generated.',
            'print_memo_url' => $memo_url,
        ]);
    }

    public function memo(Exchange $exchange): View
    {
        $exchange->load('sale.items', 'user');

        $givenItems = StockMovement::with('product')
            ->where('exchange_id', $exchange->id)
            ->get();

        // Old records have no exchange ID on their stock movements. Preserve
        // their reprints using the historical time match, bounded by the next exchange.
        $legacyDetails = false;
        if ($givenItems->isEmpty()) {
            $next = Exchange::where('sale_id', $exchange->sale_id)->where('id', '>', $exchange->id)
                ->orderBy('id')->first();
            $givenItems = StockMovement::with('product')->whereNull('exchange_id')
                ->where('reference', $exchange->sale->receipt_no)
                ->where('movement_type', 'adjustment')->where('notes', 'Exchange New Item Given')
                ->where('created_at', '>=', $exchange->created_at->copy()->subSeconds(5))
                ->when($next, fn ($q) => $q->where('created_at', '<', $next->created_at))
                ->get();
            $legacyDetails = $givenItems->isNotEmpty();
        }

        $returnedItems = ExchangeItem::with('saleItem')
            ->where('exchange_id', $exchange->id)
            ->get();

        return view('exchange.memo', compact('exchange', 'givenItems', 'returnedItems', 'legacyDetails'));
    }
}
