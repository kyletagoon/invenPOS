<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Services\CheckoutService;
use Illuminate\Http\Request;

class PosController extends Controller
{
    public function index()
    {
        $products = Product::where('is_active', true)
            ->with('category.parent') 
            ->orderBy('p_name')
            ->get()
            ->map(function ($p) {
                $mainCategoryId = null;
                $subCategoryName = 'Uncategorized';

                if ($p->category) {
                    if ($p->category->parent) {
                        $mainCategoryId = $p->category->parent_id;
                        $subCategoryName = $p->category->category_name;
                    } else {
                        $mainCategoryId = $p->category->id;
                        $subCategoryName = $p->category->category_name;
                    }
                }

                return [
                    'id'                => $p->id,
                    'p_name'            => $p->p_name,
                    'sku'               => $p->sku,
                    'barcode'           => $p->barcode,
                    'category_id'       => $mainCategoryId, 
                    'sub_category_name' => $subCategoryName, 
                    'selling_price'     => (float) $p->selling_price,
                    'p_quantity'        => (int) $p->p_quantity,
                    'image_url'         => $p->image_url,
                ];
            })->values();

        $categories = Category::whereNull('parent_id')->orderBy('category_name')->get(['id', 'category_name']);

        return view('pos.index', compact('products', 'categories'));
    }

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

    public function void(Request $request, Sale $sale)
    {
        if (!$request->user() || !$request->user()->hasRole('admin')) {
            return back()->with('error', 'Only admins can void a sale.');
        }
        
        if ($sale->status === 'voided') {
            return back()->with('error', 'This sale is already voided.');
        }

        $request->validate([
            'void_reason' => ['required', 'string', 'max:255']
        ]);

        $sale->update([
            'status' => 'voided',
            'void_reason' => $request->input('void_reason')
        ]);
        
        // Return items to stock so they can be sold again
        foreach($sale->items as $item) {
            if($item->product) {
                $newQty = $item->product->p_quantity + $item->quantity;
                $item->product->update(['p_quantity' => $newQty]);
            }
        }

        return back()->with('success', 'Mistake voided. Items have been returned to inventory.');
    }

    public function receipt(Request $request, Sale $sale)
    {
        $sale->load('items', 'payments', 'cashier');
        $change = (float) $request->query('change', 0);

        return view('pos.receipt', compact('sale', 'change'));
    }
}