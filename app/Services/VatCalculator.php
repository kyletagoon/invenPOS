<?php

namespace App\Services;

/**
 * The one place that knows how VAT is worked out (config/vat.php).
 * Checkout and Exchange both use it, so the rule can never drift apart.
 */
class VatCalculator
{
    public function rate(): float
    {
        return (float) config('vat.rate', 12);
    }

    public function inclusive(): bool
    {
        return (bool) config('vat.inclusive', true);
    }

    /**
     * @return array{vat: float, total: float}
     *   inclusive: the amount already contains VAT, so VAT is carved out and the total stays the same.
     *   exclusive: VAT is added on top of the amount.
     */
    public function split(float $amount): array
    {
        $rate = $this->rate();

        if ($this->inclusive()) {
            return [
                'vat'   => round($amount - ($amount / (1 + $rate / 100)), 2),
                'total' => $amount,
            ];
        }

        $vat = round($amount * $rate / 100, 2);

        return ['vat' => $vat, 'total' => round($amount + $vat, 2)];
    }
}
