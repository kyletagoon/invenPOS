<?php

namespace App\Support;

use App\Models\Sale;
use Illuminate\Database\Eloquent\Builder;

class ReceiptLookup
{
    private const SHORT_CODE = '/\A(CARD|BANK|C|E|M|O|N)-?0*([1-9][0-9]{0,11})\z/';

    public static function normalize(string $receipt): string
    {
        $receipt = strtoupper(trim($receipt));
        if (preg_match(self::SHORT_CODE, $receipt, $parts)) {
            return $parts[1].'-'.$parts[2];
        }
        if ($receipt !== '' && ctype_digit($receipt)) {
            return 'R-'.str_pad($receipt, 6, '0', STR_PAD_LEFT);
        }

        return $receipt;
    }

    public static function isShort(string $receipt): bool
    {
        return preg_match(self::SHORT_CODE, self::normalize($receipt)) === 1;
    }

    /** Apply to the caller's scoped query; short codes can match multiple dates. */
    public static function apply(Builder $query, string $receipt, bool $partial = false): Builder
    {
        $receipt = self::normalize($receipt);
        if (preg_match(self::SHORT_CODE, $receipt, $parts)) {
            $sequence = str_pad($parts[2], 4, '0', STR_PAD_LEFT);

            return $query->where('receipt_no', 'like', 'R-________-'.$parts[1].'-'.$sequence);
        }

        return $partial
            ? $query->where('receipt_no', 'like', '%'.$receipt.'%')
            : $query->where('receipt_no', $receipt);
    }

    public static function query(string $receipt): Builder
    {
        return self::apply(Sale::query(), $receipt);
    }
}
