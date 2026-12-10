<?php

namespace App\Support;

use App\Models\Sale;
use Illuminate\Database\Eloquent\Builder;

class ReceiptLookup
{
    /** Short codes omit the date, so callers must handle multiple matching sales. */
    public static function query(string $receipt): Builder
    {
        if (preg_match('/\A(C|E|M|CARD|BANK|O|N)-0*([1-9][0-9]{0,11})\z/', $receipt, $parts)) {
            $sequence = str_pad($parts[2], 4, '0', STR_PAD_LEFT);

            return Sale::where('receipt_no', 'like', 'R-________-'.$parts[1].'-'.$sequence);
        }

        return Sale::where('receipt_no', $receipt);
    }
}
