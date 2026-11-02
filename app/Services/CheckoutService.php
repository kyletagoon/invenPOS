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
    /** Payment methods that need the last 6 digits of the reference number. */
    private const REFERENCE_METHODS = [
        'gcash'         => 'G-Cash',
        'maya'          => 'Maya',
        'bank_transfer' => 'Bank transfer',
    ];

    public function __construct(private DiscountFactory $discounts, private PricingService $pricing) {}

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

            $base = round($subtotal - $orderDiscount, 2);

            // VAT (config/vat.php)
            $vatRate = (float) config('vat.rate', 12);
            if (config('vat.inclusive', true)) {
                // Prices already include VAT: carve it out of the total.
                $vatAmount = round($base - ($base / (1 + $vatRate / 100)), 2);
                $total     = $base;
            } else {
                // VAT is added on top.
                $vatAmount = round($base * $vatRate / 100, 2);
                $total     = round($base + $vatAmount, 2);
            }

            $payments = $this->settlePayments(
                $this->checkReferences($data['payments'] ?? []),
                $total
            );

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

            // Saved with a direct query so no model changes are needed.
            DB::table('sales')->where('id', $sale->id)->update([
                'vat_rate'   => $vatRate,
                'vat_amount' => $vatAmount,
            ]);

            $this->saveLines($sale, $lines, $cashier);
            $this->savePayments($sale, $payments);

            return $sale->refresh()->load('items', 'payments');
        });
    }

    /** Locks each product, checks stock, computes each line. Nothing is saved yet. */
    private function buildLines(array $items): array
    {
        if (count($items) === 0) {
            throw ValidationException::withMessages(['items' => 'The cart is empty.']);
        }

        // Store events that are running today (for example "all items 99")
        $events = $this->pricing->running();

        $lines = [];
        foreach ($items as $item) {
            $product = Product::lockForUpdate()->findOrFail($item['product_id']);
            $qty     = (int) $item['quantity'];

            // COLUMN NAMES (change here only if your products table differs)
            $name  = $product->p_name;
            $price = $this->pricing->effective($product, $events)['price'];
            $cost  = (float) $product->cost_price;
            $stock = (int) $product->p_quantity;

            if ($qty < 1) {
                throw ValidationException::withMessages(['items' => "Invalid quantity for {$name}."]);
            }
            if ($qty > $stock) {
                throw ValidationException::withMessages(['items' => "Not enough stock for {$name} (only {$stock} left)."]);
            }

            // The item discount is PER UNIT: 2 jeans with PHP 50 off = PHP 100 off.
            $gross        = round($price * $qty, 2);
            $unitDiscount = $this->discounts
                ->make($item['discount_type'] ?? null, (float) ($item['discount_value'] ?? 0))
                ->calculate($price);
            $discount = round($unitDiscount * $qty, 2);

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

    /**
     * E-payments need the last 6 digits of the reference number, and the same
     * reference cannot be used on two sales. Returns the payments with clean references.
     */
    private function checkReferences(array $payments): array
    {
        $seen = [];

        foreach ($payments as $i => $p) {
            $method = (string) ($p['method'] ?? '');

            if ($method === 'other' && trim((string) ($p['reference_no'] ?? '')) === '') {
                throw ValidationException::withMessages([
                    'payments' => 'Please specify the payment type for "Other".',
                ]);
            }

            if (! isset(self::REFERENCE_METHODS[$method])) {
                continue;
            }

            $label = self::REFERENCE_METHODS[$method];
            $ref   = preg_replace('/\s+/', '', (string) ($p['reference_no'] ?? ''));

            if (! preg_match('/^\d{6}$/', $ref)) {
                throw ValidationException::withMessages([
                    'payments' => "Enter the last 6 digits of the {$label} reference number.",
                ]);
            }

            $key = $method . ':' . $ref;
            if (isset($seen[$key])) {
                throw ValidationException::withMessages([
                    'payments' => "{$label} reference {$ref} is entered twice in this sale.",
                ]);
            }
            $seen[$key] = true;

            $receipt = DB::table('payments')
                ->join('sales', 'sales.id', '=', 'payments.sale_id')
                ->where('sales.status', Sale::STATUS_COMPLETED)
                ->where('payments.m_payment', $method)
                ->where('payments.reference_no', $ref)
                ->value('sales.receipt_no');

            if ($receipt) {
                throw ValidationException::withMessages([
                    'payments' => "{$label} reference {$ref} was already used on receipt {$receipt}. Please check the number.",
                ]);
            }

            $payments[$i]['reference_no'] = $ref;
        }

        return $payments;
    }

    /** Payments must cover the total. Extra money is change and can only come out of cash. */
    private function settlePayments(array $payments, float $total): array
    {
        $paid = round(array_sum(array_column($payments, 'amount')), 2);

        if ($paid + 0.009 < $total) {
            throw ValidationException::withMessages([
                'payments' => "Payments ({$paid}) are less than the total ({$total}).",
            ]);
        }

        $change = round($paid - $total, 2);
        if ($change < 0.01) {
            return $payments;
        }

        // Take the change out of the cash payments, starting from the last one.
        for ($i = count($payments) - 1; $i >= 0 && $change > 0; $i--) {
            if ($payments[$i]['method'] !== 'cash') {
                continue;
            }
            $take = min($change, (float) $payments[$i]['amount']);
            $payments[$i]['amount'] = round($payments[$i]['amount'] - $take, 2);
            $change = round($change - $take, 2);
        }

        if ($change > 0.009) {
            throw ValidationException::withMessages([
                'payments' => 'Only cash payments can have change. Check the amounts.',
            ]);
        }

        // Drop cash lines that became zero.
        return array_values(array_filter($payments, fn ($p) => (float) $p['amount'] > 0));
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