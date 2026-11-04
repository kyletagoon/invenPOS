<?php

namespace App\Bell;

use App\Models\User;

/**
 * One kind of bell notification (events, low stock, approvals...).
 * To add a new kind: write a new class that implements this, then list it in DomainServiceProvider.
 * Nothing else has to change.
 */
interface BellSource
{
    /**
     * @return array<int, array{type: string, title: string, body: string, time: \Carbon\Carbon, url: string}>
     */
    public function items(User $user): array;
}
