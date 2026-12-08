<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/** Payment identity is derived from positive amounts actually applied to the sale. */
class ReceiptPayment
{
    public static function methods(iterable $payments): array
    {
        return collect($payments)->filter(fn ($payment) => (float) data_get($payment, 'amount', 0) > 0)
            ->map(fn ($payment) => (string) (data_get($payment, 'method') ?? data_get($payment, 'm_payment')))
            ->unique()->values()->all();
    }

    public static function code(iterable $payments): string
    {
        $methods = self::methods($payments);
        if (count($methods) > 1) {
            return 'M';
        }

        return match ($methods[0] ?? '') {
            'cash' => 'C',
            'gcash', 'maya' => 'E',
            'card' => 'CARD',
            'bank_transfer' => 'BANK',
            '' => 'N',
            default => 'O',
        };
    }

    public static function label(iterable $payments, ?float $total = null): string
    {
        $methods = self::methods($payments);
        $labels = array_map(fn ($method) => match ($method) {
            'cash' => 'CASH',
            'gcash' => 'GCASH',
            'maya' => 'MAYA',
            'card' => 'CARD',
            'bank_transfer' => 'BANK TRANSFER',
            'other' => 'OTHER',
            default => strtoupper(str_replace('_', ' ', $method)),
        }, $methods);

        return count($labels) > 1 ? 'MIXED: '.implode(' + ', $labels) : ($labels[0] ?? ($total === 0.0 ? 'NO PAYMENT DUE' : 'PAYMENT NOT RECORDED'));
    }

    public static function filter(Builder $query, string $filter): void
    {
        if ($filter === 'all') {
            return;
        }
        $count = '(SELECT COUNT(DISTINCT payments.m_payment) FROM payments WHERE payments.sale_id = sales.id AND payments.amount > 0)';
        if ($filter === 'mixed') {
            $query->whereRaw($count.' > 1');
        } else {
            $query->whereRaw($count.' = 1')->whereHas('payments', fn ($payments) => $payments
                ->where('m_payment', $filter)->where('amount', '>', 0));
        }
    }
}
