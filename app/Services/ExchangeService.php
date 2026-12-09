<?php

namespace App\Services;

use App\Models\DamagedItem;
use App\Models\Exchange;
use App\Models\ExchangeItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\PaymentTypes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExchangeService
{
    public function __construct(
        private PricingService $pricing,
        private PaymentRules $paymentRules,
        private PaymentEvidenceVerifier $paymentVerifier,
    ) {}

    /** Why this sale cannot be exchanged, or null when it can. */
    public function blockReason(Sale $sale, User $user): ?string
    {
        if ($sale->status !== Sale::STATUS_COMPLETED) {
            return 'This sale is not completed, so it cannot be exchanged.';
        }

        if (! $user->hasRole('admin')) {
            $hours = (int) config('store.exchange_hours', 24);
            if ($sale->created_at->lt(now()->subHours($hours))) {
                return "Exchanges are only allowed within {$hours} hours of the purchase. Please ask an admin.";
            }
        }

        return null;
    }

    /** Lines of this sale that can still be returned. */
    public function returnableLines(Sale $sale): array
    {
        $credits = $this->lineCredits($sale);

        $returned = ExchangeItem::whereIn('sale_item_id', $sale->items->pluck('id'))
            ->selectRaw('sale_item_id, SUM(quantity) as qty')
            ->groupBy('sale_item_id')
            ->pluck('qty', 'sale_item_id');

        $lines = [];
        foreach ($sale->items as $item) {
            if ($item->quantity < 1 || ! $item->product_id) {
                continue;
            }
            $left = $item->quantity - (int) ($returned[$item->id] ?? 0);
            if ($left < 1) {
                continue;
            }
            $lines[] = [
                'item' => $item,
                'left' => $left,
                'paid_cents' => (int) round(($credits[$item->id] ?? 0) / $item->quantity),
                'unit_credit' => ($credits[$item->id] ?? 0) / 100 / $item->quantity,
                'line_credit_cents' => $credits[$item->id] ?? 0,
                'already_returned' => (int) ($returned[$item->id] ?? 0),
            ];
        }

        return $lines;
    }

    public function process(User $user, Sale $original, array $returns, array $items, ?string $reason, ?array $payment = null, ?string $clientUuid = null): Exchange
    {
        try {
            return DB::transaction(function () use ($user, $original, $returns, $items, $reason, $payment, $clientUuid) {
                $original = Sale::with('items')->lockForUpdate()->findOrFail($original->id);

                if ($clientUuid && $existing = Exchange::where('client_uuid', $clientUuid)->first()) {
                    abort_unless($existing->user_id === $user->id && $existing->sale_id === $original->id, 403);

                    return $existing;
                }

                if ($msg = $this->blockReason($original, $user)) {
                    $this->fail($msg);
                }

                // Lock all affected inventory in a stable order, and reuse the same instances
                // when a returned product is also chosen as a replacement.
                $productIds = $original->items->pluck('product_id')->merge(collect($items)->pluck('product_id'))
                    ->filter()->unique()->sort()->values();
                $lockedProducts = Product::whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

                $available = collect($this->returnableLines($original))->keyBy(fn ($l) => $l['item']->id);

                // 1. Returned items
                $returnLines = [];
                foreach ($returns as $saleItemId => $r) {
                    $qty = (int) ($r['quantity'] ?? 0);
                    if ($qty < 1) {
                        continue;
                    }

                    $line = $available[(int) $saleItemId] ?? null;
                    if (! $line) {
                        $this->fail('One of the returned items is not part of this receipt.');
                    }
                    $item = $line['item'];
                    if ($qty > $line['left']) {
                        $this->fail("Only {$line['left']} of {$item->p_name} can still be returned.");
                    }

                    $returnLines[] = [
                        'item' => $item,
                        'quantity' => $qty,
                        'condition' => ($r['condition'] ?? 'good') === 'damaged' ? 'damaged' : 'good',
                        'credit_cents' => (int) round($line['line_credit_cents'] * ($line['already_returned'] + $qty) / $item->quantity)
                            - (int) round($line['line_credit_cents'] * $line['already_returned'] / $item->quantity),
                    ];
                }

                if (count($returnLines) === 0) {
                    $this->fail('Choose at least one item to return.');
                }

                $events = $this->pricing->running();
                $newLines = [];
                foreach (collect($items)->groupBy('product_id') as $productId => $rows) {
                    $product = $lockedProducts->get($productId);
                    if (! $product || $product->archived_at || ! $product->is_active) {
                        $this->fail('A replacement product is unavailable.');
                    }
                    $qty = 0;
                    foreach ($rows as $row) {
                        $count = filter_var($row['quantity'] ?? null, FILTER_VALIDATE_INT);
                        if ($count === false || $count < 1) {
                            $this->fail('Replacement quantities must be positive whole numbers.');
                        }
                        $qty += $count;
                    }
                    if ($qty > (int) $product->p_quantity) {
                        $this->fail("Not enough stock for {$product->p_name} (only {$product->p_quantity} left).");
                    }
                    $price = (int) round($this->pricing->effective($product, $events)['price'] * 100);
                    $newLines[] = ['product' => $product, 'quantity' => $qty, 'price_cents' => $price];
                }
                if (! $newLines) {
                    $this->fail('Choose at least one replacement item.');
                }
                $credit = array_sum(array_column($returnLines, 'credit_cents'));
                $replacement = array_sum(array_map(fn ($line) => $line['price_cents'] * $line['quantity'], $newLines));
                if ($replacement < $credit) {
                    $this->fail('Replacement items must be worth at least the original amount paid for the returned items. No refunds or unused credit.');
                }
                $topUp = ($replacement - $credit) / 100;
                $received = 0;
                $payments = [];
                if ($topUp > 0) {
                    if (! in_array($payment['method'] ?? '', ['cash', 'gcash', 'maya', 'card', 'bank_transfer', 'other'], true)) {
                        $this->fail('Choose a payment method for the exchange top-up.');
                    }
                    $received = round((float) ($payment['amount'] ?? 0), 2);
                    PaymentTypes::ensureNotArchived([$payment]);
                    $payments = $this->paymentRules->settle($this->paymentRules->checkReferences([$payment]), $topUp);
                } elseif ((float) ($payment['amount'] ?? 0) > 0) {
                    $this->fail('This exchange needs no additional payment. Clear the payment amount.');
                }
                $replacementCost = array_sum(array_map(fn ($line) => (int) round((float) $line['product']->cost_price * 100) * $line['quantity'], $newLines));
                $returnedCost = array_sum(array_map(fn ($line) => $line['condition'] === 'good' ? (int) round((float) $line['item']->unit_cost * 100) * $line['quantity'] : 0, $returnLines));

                // 4. Log the exchange
                $exchange = Exchange::create([
                    'sale_id' => $original->id,
                    'user_id' => $user->id,
                    'reason' => $reason ?: null,
                    'client_uuid' => $clientUuid,
                    'return_credit' => $credit / 100, 'replacement_total' => $replacement / 100,
                    'top_up_amount' => $topUp, 'amount_received' => $received,
                    'change_amount' => round($received - $topUp, 2),
                    'cost_adjustment' => ($replacementCost - $returnedCost) / 100,
                ]);

                foreach ($payments as $pay) {
                    Payment::create(['exchange_id' => $exchange->id, 'sale_id' => null,
                        'm_payment' => $pay['method'], 'amount' => $pay['amount'],
                        'reference_no' => $pay['reference_no'] ?? null] + $this->paymentVerifier->attributes($user, $pay));
                }

                foreach ($returnLines as $r) {
                    $item = $r['item'];

                    ExchangeItem::create([
                        'exchange_id' => $exchange->id,
                        'sale_item_id' => $item->id,
                        'product_id' => $item->product_id,
                        'quantity' => $r['quantity'],
                        'item_condition' => $r['condition'],
                        'credit_amount' => $r['credit_cents'] / 100,
                    ]);

                    if ($r['condition'] === 'good') {
                        $product = $lockedProducts->get($item->product_id);
                        $product->update(['p_quantity' => $product->p_quantity + $r['quantity']]);

                        StockMovement::create([
                            'product_id' => $item->product_id,
                            'user_id' => $user->id,
                            'movement_type' => 'return',
                            'quantity_change' => $r['quantity'],
                            'reference' => $original->receipt_no,
                            'notes' => 'Exchange Returned Item',
                        ]);
                    } else {
                        DamagedItem::forceCreate([
                            'product_id' => $item->product_id,
                            'user_id' => $user->id,
                            'quantity' => $r['quantity'],
                            'reason' => 'Returned damaged in exchange '.$original->receipt_no,
                            'received_date' => now()->toDateString(),
                        ]);
                    }
                }

                foreach ($newLines as $n) {
                    $product = $n['product'];
                    $exchange->replacements()->create(['product_id' => $product->id, 'product_name' => $product->p_name,
                        'sku' => $product->sku, 'quantity' => $n['quantity'], 'unit_price' => $n['price_cents'] / 100,
                        'unit_cost' => $product->cost_price, 'line_total' => $n['price_cents'] * $n['quantity'] / 100]);
                    $product->update(['p_quantity' => $product->p_quantity - $n['quantity']]);

                    StockMovement::create([
                        'product_id' => $product->id,
                        'user_id' => $user->id,
                        'movement_type' => 'adjustment',
                        'quantity_change' => -$n['quantity'],
                        'reference' => $original->receipt_no,
                        'exchange_id' => $exchange->id,
                        'notes' => 'Exchange New Item Given',
                    ]);
                }

                return $exchange;
            });
        } catch (UniqueConstraintViolationException $error) {
            if ($clientUuid && $existing = Exchange::where('client_uuid', $clientUuid)->first()) {
                abort_unless($existing->user_id === $user->id && $existing->sale_id === $original->id, 403);

                return $existing;
            }
            $this->fail('This payment reference has already been recorded. Check the existing payment.');
        }
    }

    /** Allocate the actual receipt total once, in cents, including order discounts. */
    private function lineCredits(Sale $sale): array
    {
        $items = $sale->items->filter(fn ($item) => $item->quantity > 0)->sortBy('id');
        $base = (int) round($items->sum('line_total') * 100);
        $remaining = (int) round((float) $sale->total * 100);
        $credits = [];
        foreach ($items as $item) {
            $line = (int) round((float) $item->line_total * 100);
            $allocated = $base > 0 ? (int) round($remaining * $line / $base) : 0;
            $credits[$item->id] = $allocated;
            $base -= $line;
            $remaining -= $allocated;
        }

        return $credits;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['exchange' => $message]);
    }
}
