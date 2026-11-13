<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\PaymentEvidence;
use App\Models\User;
use App\Support\PaymentReference;
use Illuminate\Validation\ValidationException;

class PaymentEvidenceVerifier
{
    /** Called within the checkout transaction. Locks the evidence before claiming it. */
    public function attributes(User $cashier, array $payment): array
    {
        if ($payment['method'] === 'cash') {
            return [];
        }
        if (! in_array($payment['manually_verified'] ?? false, [true, 1, '1'], true)) {
            $this->fail('Confirm the received payment in the store’s own account before proceeding.');
        }
        // New payments need only a reference and cashier confirmation. Keep
        // validating legacy attachments if an older client submits one.
        if (empty($payment['receipt_evidence_id'])) {
            return ['reference_key' => PaymentReference::key($payment['method'], $payment['reference_no']),
                'manually_verified_by' => $cashier->id, 'manually_verified_at' => now()];
        }
        $proof = PaymentEvidence::lockForUpdate()->find($payment['receipt_evidence_id'] ?? '');
        if (! $proof || $proof->user_id !== $cashier->id) {
            $this->fail('Upload a receipt image using your own session.');
        }
        if ($proof->method !== $payment['method']) {
            $this->fail('The uploaded receipt belongs to a different payment method. Upload it again for this method.');
        }
        if ($proof->method === 'other' && $proof->other_type !== PaymentReference::otherType($payment['other_type'] ?? '')) {
            $this->fail('The receipt payment type changed. Upload the receipt for the selected payment type.');
        }
        if ($proof->created_at->lt(now()->subHours(config('payment-evidence.draft_hours', 24)))) {
            $this->fail('This receipt attachment expired. Upload it again.');
        }
        if (Payment::where('receipt_evidence_id', $proof->id)->orWhere('receipt_image_hash', $proof->image_hash)->exists()) {
            $this->fail('This receipt image has already been used on a sale or another split payment.');
        }

        return ['receipt_evidence_id' => $proof->id, 'receipt_image_hash' => $proof->image_hash,
            'reference_key' => PaymentReference::key($payment['method'], $payment['reference_no']),
            'manually_verified_by' => $cashier->id, 'manually_verified_at' => now()];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['payments' => $message]);
    }
}
