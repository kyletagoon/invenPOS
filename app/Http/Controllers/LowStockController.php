<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockRequest;
use Illuminate\Http\Request;

class LowStockController extends Controller
{
    public function index(Request $request)
    {
        $products = Product::lowStock()
            ->with('category')
            ->search($request->query('q'))
            ->orderBy('p_quantity')
            ->paginate(15)
            ->withQueryString();

        $pendingProductIds = StockRequest::whereIn('product_id', $products->pluck('id'))
            ->where('is_new_product', true)->where('status', '!=', StockRequest::APPROVED)
            ->pluck('product_id')->all();

        return view('low-stock.index', compact('products', 'pendingProductIds'));
    }
}
