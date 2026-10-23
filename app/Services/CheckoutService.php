<?php

namespace App\Services;

use App\Discounts\DiscountFactory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(private DiscountFactory $discounts) {}

    /**
     * $data = [
     *   'client_uuid'         => optional string (prevents double submit),
     *   'items'               => [['product_id', 'quantity', 'discount_type', 'discount_value'], ...],
     *   'order_discount_type' => 'fixed'|'percent'|null,
     *   'order_discount_value'=> number,
     *   'payments'            => [['method', 'amount', 'reference_no'], ...],
     * ]
     */
    public function checkout(User $cashier, array $data): Sale
    {
        // Same cart submitted twice (double tap) returns the same sale.
        if (!empty($data['client_uuid'])) {
            $existing = Sale::where('client_uuid', $data['client_uuid'])->first();
            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($cashier, $data) {
            $lines    = $this->buildLines($data['items'] ?? []);
            $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);

            $orderDiscount = $this->discounts
                ->make($data['order_discount_type'] ?? null, (float) ($data['order_discount_value'] ?? 0))
                ->calculate($subtotal);

            $total = round($subtotal - $orderDiscount, 2);

            $this->assertPaymentsMatch($data['payments'] ?? [], $total);

            $sale = Sale::create([
                'receipt_no'  => 'TMP-' . Str::uuid(),
                'client_uuid' => $data['client_uuid'] ?? null,
                'user_id'     => $cashier->id,
                'subtotal'    => $subtotal,
                'discount'    => $orderDiscount,
                'total'       => $total,
                'status'      => Sale::STATUS_COMPLETED,
            ]);

            $sale->update(['receipt_no' => 'R-' . str_pad($sale->id, 6, '0', STR_PAD_LEFT)]);

            $this->saveLines($sale, $lines, $cashier);
            $this->savePayments($sale, $data['payments']);

            return $sale->load('items', 'payments');
        });
    }

    /** Locks each product, checks stock, computes each line. Nothing is saved yet. */
    private function buildLines(array $items): array
    {
        if (count($items) === 0) {
            throw ValidationException::withMessages(['items' => 'The cart is empty.']);
        }

        $lines = [];
        foreach ($items as $item) {
            $product = Product::lockForUpdate()->findOrFail($item['product_id']);
            $qty     = (int) $item['quantity'];

            // COLUMN NAMES (change here only if your products table differs)
            $name  = $product->p_name;
            $price = (float) $product->selling_price;
            $cost  = (float) $product->cost_price;
            $stock = (int) $product->p_quantity;

            if ($qty < 1) {
                throw ValidationException::withMessages(['items' => "Invalid quantity for {$name}."]);
            }
            if ($qty > $stock) {
                throw ValidationException::withMessages(['items' => "Not enough stock for {$name} (only {$stock} left)."]);
            }

            $gross    = round($price * $qty, 2);
            $discount = $this->discounts
                ->make($item['discount_type'] ?? null, (float) ($item['discount_value'] ?? 0))
                ->calculate($gross);

            $lines[] = [
                'product'    => $product,
                'p_name'     => $name,
                'quantity'   => $qty,
                'unit_price' => $price,
                'unit_cost'  => $cost,
                'discount'   => $discount,
                'line_total' => round($gross - $discount, 2),
            ];
        }

        return $lines;
    }

    private function assertPaymentsMatch(array $payments, float $total): void
    {
        $paid = round(array_sum(array_column($payments, 'amount')), 2);

        if (abs($paid - $total) > 0.009) {
            throw ValidationException::withMessages([
                'payments' => "Payments ({$paid}) must equal the total ({$total}).",
            ]);
        }
    }

    private function saveLines(Sale $sale, array $lines, User $cashier): void
    {
        foreach ($lines as $line) {
            SaleItem::create([
                'sale_id'    => $sale->id,
                'product_id' => $line['product']->id,
                'p_name'     => $line['p_name'],
                'quantity'   => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'unit_cost'  => $line['unit_cost'],
                'discount'   => $line['discount'],
                'line_total' => $line['line_total'],
            ]);

            $line['product']->decrement('p_quantity', $line['quantity']);

            StockMovement::create([
                'product_id'      => $line['product']->id,
                'user_id'         => $cashier->id,
                'movement_type'   => 'sale',
                'quantity_change' => -$line['quantity'],
                'reference'       => $sale->receipt_no,
            ]);
        }
    }

    private function savePayments(Sale $sale, array $payments): void
    {
        foreach ($payments as $p) {
            Payment::create([
                'sale_id'      => $sale->id,
                'm_payment'    => $p['method'],
                'amount'       => $p['amount'],
                'reference_no' => $p['reference_no'] ?? null,
            ]);
        }
    }
}