<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\QrCode;
use Illuminate\Http\JsonResponse;

class LabelController extends Controller
{
    /** Data for the label window on the Products page. */
    public function show(Product $product): JsonResponse
    {
        return response()->json([
            'name'  => $product->p_name,
            'price' => number_format($product->selling_price, 2),
            'sku'   => $product->sku,
            'svg'   => QrCode::svg($product->sku ?: (string) $product->id, 140),
        ]);
    }
}