<?php

namespace App\Services;

use App\Models\DemoPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Deliberately has no access to checkout, stock, real payments or provider APIs. */
class PaymentSimulator
{
    public function create(User $user, array $data): DemoPayment
    {
        return DemoPayment::create(['id' => (string) Str::uuid(), 'user_id' => $user->id,
            'amount' => $data['amount'], 'wallet' => $data['wallet'], 'status' => 'pending',
            'expires_at' => now()->addSeconds(max(30, min(600, (int) config('payment-demo.ttl_seconds', 120))))]);
    }

    public function refresh(DemoPayment $payment, ?string $outcome = null): DemoPayment
    {
        if ($outcome !== null && ! in_array($outcome, ['succeeded', 'failed', 'expired', 'cancelled'], true)) {
            throw ValidationException::withMessages(['outcome' => 'Choose a supported simulation outcome.']);
        }

        return DB::transaction(function () use ($payment, $outcome) {
            $payment = DemoPayment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->status !== 'pending') {
                return $payment;
            }
            if ($payment->expires_at->lte(now())) {
                $outcome = 'expired';
            }
            if ($outcome !== null) {
                $payment->update(['status' => $outcome, 'completed_at' => now()]);
            }

            return $payment;
        });
    }
}
