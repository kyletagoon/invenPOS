<?php

namespace App\Http\Controllers;

use App\Contracts\QrSvgGenerator;
use App\Models\Product;
use Illuminate\Http\JsonResponse;

class LabelController extends Controller
{
    /** Data for the label window on the Products page. */
    public function show(Product $product, QrSvgGenerator $qr): JsonResponse
    {
        return response()->json([
            'name' => $product->p_name,
            'price' => number_format($product->selling_price, 2),
            'sku' => $product->sku,
            'svg' => $qr->svg($product->sku ?: (string) $product->id, 140),
        ]);
    }
}
