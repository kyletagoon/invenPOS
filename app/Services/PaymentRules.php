<?php

namespace App\Services;

use App\Contracts\PaymentReferenceRepository;
use Illuminate\Validation\ValidationException;

/** Rules for the payments of one sale. Knows nothing about carts, stock or the database. */
class PaymentRules
{
    /** Payment methods that need the last 6 digits of the reference number. */
    private const REFERENCE_METHODS = [
        'gcash'         => 'G-Cash',
        'maya'          => 'Maya',
        'bank_transfer' => 'Bank transfer',
    ];

    public function __construct(private PaymentReferenceRepository $references) {}

    /**
     * E-payments (including "Other") need the last 6 digits of the reference number, and the same
     * reference cannot be used on two sales. Returns the payments with clean references.
     */
    public function checkReferences(array $payments): array
    {
        $seen = [];

        foreach ($payments as $i => $p) {
            $method = (string) ($p['method'] ?? '');
            $isOther = $method === 'other';

            if (! $isOther && ! isset(self::REFERENCE_METHODS[$method])) {
                continue;
            }

            // "Other" is an e-payment we have no button for: it needs its type name too.
            $label = self::REFERENCE_METHODS[$method] ?? 'Other';
            if ($isOther) {
                $type = trim(preg_replace('/\s+/', ' ', (string) ($p['other_type'] ?? '')));
                if ($type === '') {
                    throw ValidationException::withMessages([
                        'payments' => 'Please specify the payment type for "Other".',
                    ]);
                }
                $type  = mb_convert_case($type, MB_CASE_TITLE);
                $label = $type;
            }

            $ref = preg_replace('/\s+/', '', (string) ($p['reference_no'] ?? ''));

            if (! preg_match('/^\d{6}$/', $ref)) {
                throw ValidationException::withMessages([
                    'payments' => "Enter the last 6 digits of the {$label} reference number.",
                ]);
            }

            // What is saved: "Maya QR · 123456" for Other, just the 6 digits for the rest.
            $stored = $isOther ? "{$label} · {$ref}" : $ref;

            $key = $method . ':' . $stored;
            if (isset($seen[$key])) {
                throw ValidationException::withMessages([
                    'payments' => "{$label} reference {$ref} is entered twice in this sale.",
                ]);
            }
            $seen[$key] = true;

            $receipt = $this->references->receiptUsing($method, $stored);
            if ($receipt) {
                throw ValidationException::withMessages([
                    'payments' => "{$label} reference {$ref} was already used on receipt {$receipt}. Please check the number.",
                ]);
            }

            $payments[$i]['reference_no'] = $stored;
            unset($payments[$i]['other_type']);
        }

        return $payments;
    }

    /** Payments must cover the total. Extra money is change and can only come out of cash. */
    public function settle(array $payments, float $total): array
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
}
