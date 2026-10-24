<?php

namespace App\Http\Controllers;

use App\Models\Product;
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

        return view('low-stock.index', compact('products'));
    }
}