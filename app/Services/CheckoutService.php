<?php

namespace App\Services;

use App\Discounts\DiscountFactory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\PaymentTypes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(
        private DiscountFactory $discounts,
        private PricingService $pricing,
        private PaymentRules $paymentRules,
        private PaymentEvidenceVerifier $evidence,
        private ReceiptNumberService $receiptNumbers,
    ) {}

    public function checkout(User $cashier, array $data): Sale
    {
        if (! empty($data['client_uuid'])) {
            $existing = Sale::where('client_uuid', $data['client_uuid'])->first();
            if ($existing) {
                abort_unless($existing->user_id === $cashier->id, 403);

                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($cashier, $data) {
                $lines = $this->buildLines($data['items'] ?? []);
                $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);

                $orderDiscount = $this->discounts->discountFor(
                    $data['order_discount_type'] ?? null, (float) ($data['order_discount_value'] ?? 0), $subtotal,
                );

                $base = round($subtotal - $orderDiscount, 2);

                // This store is non-VAT. Legacy VAT settings must not affect new sales.
                $total = $base;

                PaymentTypes::ensureNotArchived($data['payments'] ?? []);
                $payments = $this->paymentRules->settle(
                    $this->paymentRules->checkReferences($data['payments'] ?? []),
                    $total
                );

                $soldAt = now();
                $sale = Sale::create([
                    'receipt_no' => $this->receiptNumbers->next($soldAt, $payments),
                    'created_at' => $soldAt,
                    'client_uuid' => $data['client_uuid'] ?? null,
                    'user_id' => $cashier->id,
                    'subtotal' => $subtotal,
                    'discount' => $orderDiscount,
                    'total' => $total,
                    'cash_change' => max(0, round(array_sum(array_column($data['payments'], 'amount')) - $total, 2)),
                    'vat_rate' => 0,
                    'vat_amount' => 0,
                    'status' => Sale::STATUS_COMPLETED,
                ]);

                $this->saveLines($sale, $lines, $cashier);
                $this->savePayments($sale, $payments, $cashier);

                return $sale->refresh()->load('items', 'payments');
            }, 5);
        } catch (UniqueConstraintViolationException $error) {
            if (! empty($data['client_uuid']) && $existing = Sale::where('client_uuid', $data['client_uuid'])->first()) {
                abort_unless($existing->user_id === $cashier->id, 403);

                return $existing;
            }
            throw ValidationException::withMessages(['payments' => 'This payment reference or receipt image has already been recorded. Check the existing receipts.']);
        }
    }

    private function buildLines(array $items): array
    {
        if (count($items) === 0) {
            throw ValidationException::withMessages(['items' => 'The cart is empty.']);
        }

        $productIds = array_map(fn ($item) => (int) $item['product_id'], $items);
        if (count(array_unique($productIds)) !== count($productIds)) {
            throw ValidationException::withMessages(['items' => 'A product can appear only once in the cart. Update its quantity instead.']);
        }

        $events = $this->pricing->running();
        $lines = [];

        foreach ($items as $item) {
            $product = Product::lockForUpdate()->findOrFail($item['product_id']);
            if ($product->archived_at || ! $product->is_active) {
                throw ValidationException::withMessages(['items' => "{$product->p_name} is no longer available for sale. Remove it from the cart."]);
            }
            $qty = (int) $item['quantity'];

            $name = $product->p_name;
            $price = $this->pricing->effective($product, $events)['price'];
            $cost = (float) $product->cost_price;
            $stock = (int) $product->p_quantity;

            if ($qty < 1) {
                throw ValidationException::withMessages(['items' => "Invalid quantity for {$name}."]);
            }
            if ($qty > $stock) {
                throw ValidationException::withMessages(['items' => "Not enough stock for {$name} (only {$stock} left)."]);
            }

            $gross = round($price * $qty, 2);
            $unitDiscount = $this->discounts->discountFor(
                $item['discount_type'] ?? null, (float) ($item['discount_value'] ?? 0), $price,
            );
            $discount = round($unitDiscount * $qty, 2);

            $lines[] = [
                'product' => $product,
                'p_name' => $name,
                'quantity' => $qty,
                'unit_price' => $price,
                'unit_cost' => $cost,
                'discount' => $discount,
                'line_total' => round($gross - $discount, 2),
            ];
        }

        return $lines;
    }

    private function saveLines(Sale $sale, array $lines, User $cashier): void
    {
        foreach ($lines as $line) {
            SaleItem::create([
                'sale_id' => $sale->id,
                'product_id' => $line['product']->id,
                'p_name' => $line['p_name'],
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'unit_cost' => $line['unit_cost'],
                'discount' => $line['discount'],
                'line_total' => $line['line_total'],
            ]);

            // FIXED: Replaced decrement() with update() so the Observer fires!
            $newQty = $line['product']->p_quantity - $line['quantity'];
            $line['product']->update(['p_quantity' => $newQty]);

            StockMovement::create([
                'product_id' => $line['product']->id,
                'user_id' => $cashier->id,
                'movement_type' => 'sale',
                'quantity_change' => -$line['quantity'],
                'reference' => $sale->receipt_no,
            ]);
        }
    }

    private function savePayments(Sale $sale, array $payments, User $cashier): void
    {
        foreach ($payments as $p) {
            $evidence = $this->evidence->attributes($cashier, $p);
            Payment::create($evidence + [
                'sale_id' => $sale->id,
                'm_payment' => $p['method'],
                'amount' => $p['amount'],
                'reference_no' => $p['reference_no'] ?? null,
            ]);
        }
    }
}
