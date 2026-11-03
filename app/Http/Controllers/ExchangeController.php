<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExchangeRequest;
use App\Models\Category;
use App\Models\Exchange;
use App\Models\Product;
use App\Models\Sale;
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
            $receipt = 'R-' . str_pad($receipt, 6, '0', STR_PAD_LEFT); // "12" becomes R-000012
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

        // Prices include store events running today, the same as the POS
        $events = $sale ? $pricing->running() : [];

        $products = $sale
            ? Product::where('is_active', true)->where('p_quantity', '>', 0)->orderBy('p_name')->get()
                ->map(fn ($p) => [
                    'id'       => $p->id,
                    'name'     => $p->p_name,
                    'sku'      => $p->sku,
                    'barcode'  => $p->barcode,
                    'category' => $p->category_id,
                    'image'    => $p->image_url,
                    'price'    => (float) $pricing->effective($p, $events)['price'],
                    'stock'    => (int) $p->p_quantity,
                ])->values()
            : collect();

        $categories = $sale ? Category::orderBy('category_name')->get(['id', 'category_name']) : collect();

        $recent = Exchange::with('sale', 'exchangeSale', 'user')
            ->when(! $user->hasRole('admin'), fn ($q) => $q->where('user_id', $user->id))
            ->latest('created_at')
            ->limit(15)
            ->get();

        return view('exchange.index', compact('sale', 'lines', 'error', 'receipt', 'products', 'categories', 'recent'));
    }

    public function store(ExchangeRequest $request, ExchangeService $exchanges): RedirectResponse
    {
        $original = Sale::findOrFail($request->input('original_sale_id'));

        $sale = $exchanges->process(
            $request->user(),
            $original,
            $request->input('returns', []),
            $request->input('items', []),
            $request->input('payment'),
            $request->input('reason'),
        );

        $paid   = (float) data_get($request->input('payment'), 'amount', 0);
        $change = (float) $sale->total > 0 ? max(0, round($paid - (float) $sale->total, 2)) : 0;

        return redirect()->route('pos.receipt', ['sale' => $sale, 'change' => $change]);
    }
}