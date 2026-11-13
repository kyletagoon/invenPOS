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
                'paid_cents' => (int) round((float) $item->line_total * $ratio / $item->quantity * 100),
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
                ];
            }

            if (count($returnLines) === 0) {
                $this->fail('Choose at least one item to return.');
            }

            // Match each replacement to one selected receipt line before aggregating stock.
            $events = $this->pricing->running();
            $selected = collect($returnLines)->keyBy(fn ($line) => $line['item']->id);
            $matched = [];
            foreach ($items as $row) {
                $saleItemId = (int) ($row['sale_item_id'] ?? 0);
                $returned = $selected->get($saleItemId);
                if (! $returned) {
                    $this->fail('Choose the returned receipt item for every replacement.');
                }
                $product = $lockedProducts->get($row['product_id']);
                if (! $product || ! $product->is_active) {
                    $this->fail('A replacement product is unavailable.');
                }
                $qty = (int) $row['quantity'];
                if ($qty < 1) {
                    $this->fail('Replacement quantities must be positive whole numbers.');
                }
                $item = $returned['item'];
                $paidCents = (int) round((float) $item->line_total * $ratio / $item->quantity * 100);
                $priceCents = (int) round($this->pricing->effective($product, $events)['price'] * 100);
                if ($product->id !== $item->product_id && $priceCents !== $paidCents) {
                    $this->fail('Choose the same product or a replacement at the exact same price originally paid per item.');
                }
                $matched[$saleItemId] = ($matched[$saleItemId] ?? 0) + $qty;
            }
            foreach ($returnLines as $returned) {
                if (($matched[$returned['item']->id] ?? 0) !== $returned['quantity']) {
                    $this->fail('Each returned item needs exactly one replacement. Check the quantities for every receipt line.');
                }
            }

            $newLines = [];
            foreach (collect($items)->groupBy('product_id') as $productId => $rows) {
                $product = $lockedProducts->get($productId);
                $qty = (int) $rows->sum('quantity');
                if ($qty > (int) $product->p_quantity) {
                    $this->fail("Not enough stock for {$product->p_name} (only {$product->p_quantity} left).");
                }
                $newLines[] = ['product' => $product, 'quantity' => $qty];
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
