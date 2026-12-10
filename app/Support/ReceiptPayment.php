<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Payment identity is derived from positive amounts actually applied to the sale. */
class ReceiptPayment
{
    public static function methods(iterable $payments): array
    {
        return collect($payments)->filter(fn ($payment) => (float) data_get($payment, 'amount', 0) > 0)
            ->map(fn ($payment) => self::identity($payment))
            ->unique()->values()->all();
    }

    private static function customName($payment): string
    {
        $name = (string) data_get($payment, 'other_type', '');
        $reference = (string) data_get($payment, 'reference_no', '');

        return $name !== '' ? $name : (str_contains($reference, '·') ? trim(explode('·', $reference, 2)[0]) : '');
    }

    private static function identity($payment): string
    {
        $method = (string) (data_get($payment, 'method') ?? data_get($payment, 'm_payment'));
        $name = self::customName($payment);

        return $method === 'other' && $name !== '' ? 'type:'.PaymentReference::canonical('cash', $name) : $method;
    }

    /** One SQL identity per actual payment type, including named custom methods. */
    private static function identitySql(): string
    {
        $key = "UPPER(SUBSTR(payments.reference_no, 1, INSTR(payments.reference_no, '·') - 1))";
        foreach ([' ', '.', '&', '(', ')', '/', '-'] as $character) {
            $key = "REPLACE($key, '$character', '')";
        }

        return "CASE WHEN payments.m_payment = 'other' AND INSTR(payments.reference_no, '·') > 0 THEN $key ELSE UPPER(REPLACE(payments.m_payment, '_', '')) END";
    }

    public static function filterOptions(): array
    {
        $active = ['all' => 'All methods'];
        $archived = [];
        $configured = [];
        foreach (DB::table('payment_types')->orderBy('name')->get() as $type) {
            $method = PaymentTypes::method($type->name_key);
            $token = $method === 'other' ? 'type:'.$type->name_key : $method;
            $configured[] = $token;
            if ($type->archived_at) {
                $archived[$token] = $type->name;
            } else {
                $active[$token] = $type->name;
            }
        }
        // Keep historical built-in methods searchable even if never configured.
        foreach (DB::table('payments')->where('amount', '>', 0)
            ->where(fn ($query) => $query->where('m_payment', '!=', 'other')
                ->orWhereRaw("INSTR(COALESCE(reference_no, ''), '·') = 0"))
            ->distinct()->pluck('m_payment') as $method) {
            if (! in_array($method, $configured, true) && in_array($method, ['cash', 'gcash', 'maya', 'card', 'bank_transfer'], true)) {
                $archived[$method] = strtoupper(str_replace('_', ' ', $method)).' (historical)';
            }
        }

        return [$active, $archived];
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

    /** Readable names for the printed receipt, without reference numbers. */
    public static function displayMethods(iterable $payments): array
    {
        return collect($payments)->filter(fn ($payment) => (float) data_get($payment, 'amount', 0) > 0)
            ->unique(fn ($payment) => self::identity($payment))
            ->map(function ($payment) {
                $method = (string) (data_get($payment, 'method') ?? data_get($payment, 'm_payment'));

                return match ($method) {
                    'cash' => 'Cash',
                    'gcash' => 'GCash',
                    'maya' => 'Maya',
                    'card' => 'Card',
                    'bank_transfer' => 'Bank transfer',
                    'other' => self::customName($payment) ?: 'Other',
                    default => ucfirst(str_replace('_', ' ', $method)),
                };
            })->values()->all();
    }

    public static function label(iterable $payments, ?float $total = null): string
    {
        $methods = self::methods($payments);
        $names = collect($payments)->mapWithKeys(fn ($payment) => [self::identity($payment) => self::customName($payment)])->all();
        $labels = array_map(fn ($method) => match ($method) {
            'cash' => 'CASH',
            'gcash' => 'GCASH',
            'maya' => 'MAYA',
            'card' => 'CARD',
            'bank_transfer' => 'BANK TRANSFER',
            'other' => 'OTHER',
            default => strtoupper(($names[$method] ?? '') !== '' ? $names[$method] : str_replace('_', ' ', $method)),
        }, $methods);

        return count($labels) > 1 ? 'MIXED: '.implode(' + ', $labels) : ($labels[0] ?? ($total === 0.0 ? 'NO PAYMENT DUE' : 'PAYMENT NOT RECORDED'));
    }

    public static function filter(Builder $query, string $method, string $arrangement = 'all'): void
    {
        $identity = self::identitySql();
        $count = '(SELECT COUNT(DISTINCT '.$identity.') FROM payments WHERE payments.sale_id = sales.id AND payments.amount > 0)';
        if ($arrangement === 'single') {
            $query->whereRaw($count.' = 1');
        } elseif ($arrangement === 'split') {
            $query->whereRaw($count.' > 1');
        }
        if ($method !== 'all') {
            $key = str_starts_with($method, 'type:') ? substr($method, 5) : strtoupper(str_replace('_', '', $method));
            $query->whereHas('payments', fn ($payments) => $payments
                ->whereRaw($identity.' = ?', [$key])->where('amount', '>', 0));
        }
    }
}
