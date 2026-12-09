<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentTypes
{
    private const METHODS = [
        'CASH' => 'cash', 'GCASH' => 'gcash', 'MAYA' => 'maya',
        'BANKTRANSFER' => 'bank_transfer', 'CARD' => 'card',
    ];

    public static function current(): Collection
    {
        return DB::table('payment_types')->whereNull('archived_at')->orderBy('name')->get();
    }

    public static function method(string $key): string
    {
        return self::METHODS[$key] ?? 'other';
    }

    /** Reject archived methods, including attempts to submit them as Other. */
    public static function ensureNotArchived(array $payments): void
    {
        $keys = collect($payments)->map(function ($payment) {
            $method = (string) ($payment['method'] ?? '');

            return PaymentReference::canonical('cash', $method === 'other'
                ? (string) ($payment['other_type'] ?? '') : $method);
        })->unique()->values()->all();

        $archived = DB::table('payment_types')->whereIn('name_key', $keys)
            ->orderBy('name_key')->lockForUpdate()->get()->first(fn ($type) => $type->archived_at !== null);
        if ($archived) {
            throw ValidationException::withMessages([
                'payments' => $archived->name.' is archived. Choose another payment method.',
            ]);
        }
    }
}
