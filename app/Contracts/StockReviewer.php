<?php

namespace App\Contracts;

use App\Models\StockRequest;
use App\Models\User;

/** For admins who approve or reject stock requests. */
interface StockReviewer
{
    public function approve(StockRequest $stockRequest, User $admin): void;

    public function reject(StockRequest $stockRequest, User $admin, ?string $note = null): void;
}
