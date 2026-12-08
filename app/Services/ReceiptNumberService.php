<?php

namespace App\Services;

use App\Support\ReceiptPayment;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

class ReceiptNumberService
{
    public function next(CarbonInterface $soldAt, array $payments): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Receipt numbers must be allocated inside the checkout transaction.');
        }
        $day = $soldAt->copy()->timezone(config('app.timezone'))->toDateString();
        // The date is unique. UPDATE holds a write lock until checkout commits or rolls back.
        DB::table('receipt_sequences')->insertOrIgnore(['business_date' => $day, 'last_number' => 0]);
        DB::table('receipt_sequences')->where('business_date', $day)->increment('last_number');
        $number = DB::table('receipt_sequences')->where('business_date', $day)->value('last_number');

        return 'R-'.str_replace('-', '', $day).'-'.ReceiptPayment::code($payments).'-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
