<?php

namespace App\Services;

use App\Models\DamagedItem;
use App\Models\Exchange;
use App\Models\ExchangeItem;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExchangeService
{
    public function __construct(
        private PricingService $pricing,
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
                'item' => $item,
                'left' => $left,
                'credit_total' => (float) $item->line_total * $ratio,
                'unit_credit' => round((float) $item->line_total * $ratio / $item->quantity, 4),
            ];
        }

        return $lines;
    }

    public function process(User $user, Sale $original, array $returns, array $items, ?string $reason): Exchange
    {
        return DB::transaction(function () use ($user, $original, $returns, $items, $reason) {
            $original = Sale::with('items')->lockForUpdate()->findOrFail($original->id);

            if ($msg = $this->blockReason($original, $user)) {
                $this->fail($msg);
            }

            // Lock all affected inventory in a stable order, and reuse the same instances
            // when a returned product is also chosen as a replacement.
            $productIds = $original->items->pluck('product_id')->merge(collect($items)->pluck('product_id'))
                ->filter()->unique()->sort()->values();
            $lockedProducts = Product::whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $ratio = $this->ratio($original);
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
                    'item' => $item,
                    'quantity' => $qty,
                    'condition' => ($r['condition'] ?? 'good') === 'damaged' ? 'damaged' : 'good',
                ];
            }
            $credit = round($credit, 2);

            if (count($returnLines) === 0) {
                $this->fail('Choose at least one item to return.');
            }

            // 2. Replacement items
            $events = $this->pricing->running();
            $newLines = [];
            $taken = 0.0;

            $items = collect($items)->groupBy('product_id')->map(fn ($rows, $id) => [
                'product_id' => $id,
                'quantity' => $rows->sum('quantity'),
            ]);
            foreach ($items as $row) {
                $product = $lockedProducts->get($row['product_id']);
                if (! $product) {
                    $this->fail('A replacement product no longer exists.');
                }
                $qty = (int) $row['quantity'];

                if ($qty < 1) {
                    $this->fail("Invalid quantity for {$product->p_name}.");
                }
                if (! $product->is_active) {
                    $this->fail("{$product->p_name} is not active.");
                }
                if ($qty > (int) $product->p_quantity) {
                    $this->fail("Not enough stock for {$product->p_name} (only {$product->p_quantity} left).");
                }

                $price = (float) $this->pricing->effective($product, $events)['price'];
                $lineTotal = round($price * $qty, 2);
                $taken += $lineTotal;
                $newLines[] = ['product' => $product, 'quantity' => $qty];
            }
            $taken = round($taken, 2);

            if (count($newLines) === 0) {
                $this->fail('Choose at least one replacement item.');
            }

            // 3. STRICT PRICE MATCH ENFORCEMENT
            if ((int) round($taken * 100) !== (int) round($credit * 100)) {
                $this->fail('Exchanges are only allowed for the exact same price. Price difference detected.');
            }

            // 4. Log the exchange
            $exchange = Exchange::create([
                'sale_id' => $original->id,
                'user_id' => $user->id,
                'reason' => $reason ?: null,
            ]);

            foreach ($returnLines as $r) {
                $item = $r['item'];

                ExchangeItem::create([
                    'exchange_id' => $exchange->id,
                    'sale_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'quantity' => $r['quantity'],
                    'item_condition' => $r['condition'],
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
    }

    private function ratio(Sale $sale): float
    {
        return (float) $sale->subtotal > 0 ? (float) $sale->total / (float) $sale->subtotal : 1.0;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['exchange' => $message]);
    }
}
