<?php

namespace App\Services;

use App\Models\DamagedItem;
use App\Models\Exchange;
use App\Models\ExchangeItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExchangeService
{
    public function __construct(
        private PricingService $pricing,
        private VatCalculator $vat,
        private PaymentRules $paymentRules,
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
        $ratio = $this->ratio($sale);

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
                'item'        => $item,
                'left'        => $left,
                // What the customer really paid per piece (after item and order discounts)
                'unit_credit' => round((float) $item->line_total * $ratio / $item->quantity, 4),
            ];
        }

        return $lines;
    }

    /**
     * @param array $returns  [sale_item_id => ['quantity' => n, 'condition' => good|damaged]]
     * @param array $items    [['product_id' => id, 'quantity' => n], ...]
     * @param array|null $payment ['method' => ..., 'amount' => ..., 'reference_no' => ...]
     */
    public function process(User $user, Sale $original, array $returns, array $items, ?array $payment, ?string $reason): Sale
    {
        return DB::transaction(function () use ($user, $original, $returns, $items, $payment, $reason) {
            $original = Sale::with('items')->lockForUpdate()->findOrFail($original->id);

            if ($msg = $this->blockReason($original, $user)) {
                $this->fail($msg);
            }

            $ratio     = $this->ratio($original);
            $available = collect($this->returnableLines($original))->keyBy(fn ($l) => $l['item']->id);

            // 1. Returned items
            $returnLines = [];
            $credit = 0.0;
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

                $lineCredit = round((float) $item->line_total * $ratio * $qty / $item->quantity, 2);
                $credit += $lineCredit;

                $returnLines[] = [
                    'item'      => $item,
                    'quantity'  => $qty,
                    'credit'    => $lineCredit,
                    'condition' => ($r['condition'] ?? 'good') === 'damaged' ? 'damaged' : 'good',
                ];
            }
            $credit = round($credit, 2);

            if (count($returnLines) === 0) {
                $this->fail('Choose at least one item to return.');
            }

            // 2. Replacement items (store events that are running today apply here too)
            $events = $this->pricing->running();

            $newLines = [];
            $taken = 0.0;
            foreach ($items as $row) {
                $product = Product::lockForUpdate()->findOrFail($row['product_id']);
                $qty     = (int) $row['quantity'];

                if ($qty < 1) {
                    $this->fail("Invalid quantity for {$product->p_name}.");
                }
                if (! $product->is_active) {
                    $this->fail("{$product->p_name} is not active.");
                }
                if ($qty > (int) $product->p_quantity) {
                    $this->fail("Not enough stock for {$product->p_name} (only {$product->p_quantity} left).");
                }

                $price     = (float) $this->pricing->effective($product, $events)['price'];
                $lineTotal = round($price * $qty, 2);
                $taken += $lineTotal;
                $newLines[] = ['product' => $product, 'quantity' => $qty, 'price' => $price, 'line_total' => $lineTotal];
            }
            $taken = round($taken, 2);

            if (count($newLines) === 0) {
                $this->fail('Choose at least one replacement item. Refunds are not allowed.');
            }

            // 3. The difference (no refunds)
            $diff = round($taken - $credit, 2);
            if ($diff < 0) {
                $this->fail('The replacement items cost PHP ' . number_format(abs($diff), 2)
                    . ' less than the returned items. No refunds: add more items worth at least that amount.');
            }

            // VAT, same rule as checkout (one shared class)
            $vatRate = $this->vat->rate();
            ['vat' => $vatAmount, 'total' => $total] = $this->vat->split($diff);

            // 4. Payment of the difference
            if ($total > 0) {
                $method = $payment['method'] ?? null;
                $amount = round((float) ($payment['amount'] ?? 0), 2);

                if (! $method) {
                    $this->fail('Choose how the customer pays the difference.');
                }
                if ($amount + 0.009 < $total) {
                    $this->fail('The payment is less than the amount due (PHP ' . number_format($total, 2) . ').');
                }
                if ($method !== 'cash' && $amount - $total > 0.009) {
                    $this->fail('Only cash can have change. Enter the exact amount for this payment type.');
                }

                // Same reference rules as the POS (6 digits, no reuse, "Other" needs its type name)
                $checked = $this->paymentRules->checkReferences([[
                    'method'       => $method,
                    'amount'       => $amount,
                    'reference_no' => $payment['reference_no'] ?? null,
                    'other_type'   => $payment['other_type'] ?? null,
                ]]);
                $payment['reference_no'] = $checked[0]['reference_no'] ?? null;
            }

            // 5. Save the new sale
            $sale = Sale::create([
                'receipt_no' => 'TMP-' . Str::uuid(),
                'user_id'    => $user->id,
                'subtotal'   => $diff,
                'discount'   => 0,
                'total'      => $total,
                'status'     => Sale::STATUS_COMPLETED,
            ]);
            $sale->update(['receipt_no' => 'R-' . str_pad($sale->id, 6, '0', STR_PAD_LEFT)]);

            DB::table('sales')->where('id', $sale->id)->update([
                'vat_rate'   => $vatRate,
                'vat_amount' => $vatAmount,
            ]);

            $exchange = Exchange::create([
                'sale_id'          => $original->id,
                'exchange_sale_id' => $sale->id,
                'user_id'          => $user->id,
                'reason'           => $reason ?: null,
            ]);

            // Returned lines: negative quantity and negative amount, so reports net out correctly
            foreach ($returnLines as $r) {
                $item = $r['item'];

                SaleItem::create([
                    'sale_id'    => $sale->id,
                    'product_id' => $item->product_id,
                    'p_name'     => $item->p_name,
                    'quantity'   => -$r['quantity'],
                    'unit_price' => $item->unit_price,
                    'unit_cost'  => $item->unit_cost,
                    'discount'   => 0,
                    'line_total' => -$r['credit'],
                ]);

                ExchangeItem::create([
                    'exchange_id'    => $exchange->id,
                    'sale_item_id'   => $item->id,
                    'product_id'     => $item->product_id,
                    'quantity'       => $r['quantity'],
                    'item_condition' => $r['condition'],
                ]);

                if ($r['condition'] === 'good') {
                    Product::where('id', $item->product_id)->increment('p_quantity', $r['quantity']);

                    StockMovement::create([
                        'product_id'      => $item->product_id,
                        'user_id'         => $user->id,
                        'movement_type'   => 'return',
                        'quantity_change' => $r['quantity'],
                        'reference'       => $sale->receipt_no,
                        'notes'           => 'Exchange for ' . $original->receipt_no,
                    ]);
                } else {
                    DamagedItem::forceCreate([
                        'product_id'    => $item->product_id,
                        'user_id'       => $user->id,
                        'quantity'      => $r['quantity'],
                        'reason'        => 'Returned damaged in exchange ' . $sale->receipt_no,
                        'received_date' => now()->toDateString(),
                    ]);
                }
            }

            // Replacement lines: normal sale lines
            foreach ($newLines as $n) {
                $product = $n['product'];

                SaleItem::create([
                    'sale_id'    => $sale->id,
                    'product_id' => $product->id,
                    'p_name'     => $product->p_name,
                    'quantity'   => $n['quantity'],
                    'unit_price' => $n['price'],
                    'unit_cost'  => $product->cost_price,
                    'discount'   => 0,
                    'line_total' => $n['line_total'],
                ]);

                $product->decrement('p_quantity', $n['quantity']);

                StockMovement::create([
                    'product_id'      => $product->id,
                    'user_id'         => $user->id,
                    'movement_type'   => 'sale',
                    'quantity_change' => -$n['quantity'],
                    'reference'       => $sale->receipt_no,
                    'notes'           => 'Exchange for ' . $original->receipt_no,
                ]);
            }

            if ($total > 0) {
                Payment::create([
                    'sale_id'      => $sale->id,
                    'm_payment'    => $payment['method'],
                    'amount'       => $total, // the change is not stored, same as the POS
                    'reference_no' => $payment['reference_no'] ?? null,
                ]);
            }

            return $sale->refresh()->load('items', 'payments');
        });
    }

    /** Share of the sale actually paid (covers the order discount). */
    private function ratio(Sale $sale): float
    {
        return (float) $sale->subtotal > 0 ? (float) $sale->total / (float) $sale->subtotal : 1.0;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['exchange' => $message]);
    }
}