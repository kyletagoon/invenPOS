<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExchangeRequest;
use App\Models\Category;
use App\Models\Exchange;
use App\Models\ExchangeItem;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\ExchangeService;
use App\Services\PricingService;
use App\Support\ReceiptLookup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ExchangeController extends Controller
{
    public function index(Request $request, ExchangeService $exchanges, PricingService $pricing): View
    {
        $request->validate(['receipt' => ['nullable', 'string', 'max:50']]);
        /** @var User $user */
        $user = Auth::user();

        $receiptMatches = null;
        $sale = null;
        $lines = [];
        $error = null;

        $receipt = strtoupper(trim((string) $request->query('receipt', '')));
        if ($receipt !== '' && ctype_digit($receipt)) {
            $receipt = 'R-'.str_pad($receipt, 6, '0', STR_PAD_LEFT);
        }

        if ($receipt !== '') {
            $receiptMatches = ReceiptLookup::query($receipt)->with('cashier', 'payments')
                ->latest('created_at')->latest('id')->paginate(10)->withQueryString();
            if ($receiptMatches->total() > 1) {
                foreach ($receiptMatches as $match) {
                    $match->lookup_block_reason = $exchanges->blockReason($match, $user);
                }
            } elseif ($receiptMatches->total() === 1) {
                $sale = $receiptMatches->first()->load('items.product:id,image_path');
            }

            if ($receiptMatches->total() === 0) {
                $error = 'No receipt found with that number.';
            } elseif ($sale && ($msg = $exchanges->blockReason($sale, $user))) {
                $error = $msg;
                $sale = null;
            } elseif ($sale) {
                $lines = $exchanges->returnableLines($sale);
                if (count($lines) === 0) {
                    $error = 'Nothing is left to exchange on this receipt.';
                    $sale = null;
                }
            }
        }

        $events = $sale ? $pricing->running() : [];

        $products = $sale
            ? Product::available()->where('p_quantity', '>', 0)->orderBy('p_name')->get()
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

        $categories = $sale ? Category::current()->orderBy('category_name')->get(['id', 'category_name']) : collect();

        $recent = Exchange::with('sale', 'user')
            ->when(! $user->hasRole('admin'), fn ($q) => $q->where('user_id', $user->id))
            ->latest('created_at')
            ->limit(15)
            ->get();

        return view('exchange.index', compact('sale', 'lines', 'error', 'receipt', 'products', 'categories', 'recent', 'receiptMatches'));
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
            $request->input('payment'),
            $request->input('client_uuid'),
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
        $user = Auth::user();
        abort_unless($user->hasRole('admin') || $exchange->user_id === $user->id, 403);
        $exchange->load('sale.items', 'user', 'replacements', 'payments');

        $givenItems = $exchange->replacementDetails();
        $legacyDetails = $givenItems->isNotEmpty() && $givenItems->first()->exchange_id === null;

        $returnedItems = ExchangeItem::with('saleItem')
            ->where('exchange_id', $exchange->id)
            ->get();

        return view('exchange.memo', compact('exchange', 'givenItems', 'returnedItems', 'legacyDetails'));
    }
}
