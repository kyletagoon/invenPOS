<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LabelController extends Controller
{
    public function show(Request $request, Product $product): View
    {
        $copies = max(1, min(60, (int) $request->query('copies', 1)));

        return view('labels.show', compact('product', 'copies'));
    }
}