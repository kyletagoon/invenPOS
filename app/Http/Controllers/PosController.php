<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Models\Product;
use App\Models\Sale;
use App\Services\CheckoutService;
use Illuminate\Http\Request;

class PosController extends Controller
{
    public function index()
    {
        return view('pos.index');
    }

    // Used by the search box and by the scanner (a scanner just types the code + Enter).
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

    public function receipt(Request $request, Sale $sale)
    {
        $sale->load('items', 'payments', 'cashier');
        $change = (float) $request->query('change', 0);

        return view('pos.receipt', compact('sale', 'change'));
    }
}