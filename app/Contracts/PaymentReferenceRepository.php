<?php

namespace App\Contracts;

/**
 * What the payment rules need to know about past payments.
 * The rules depend on this contract, not on the database.
 */
interface PaymentReferenceRepository
{
    /** Receipt number of the completed sale that already used this reference, or null if it is unused. */
    public function receiptUsing(string $method, string $reference): ?string;
}
