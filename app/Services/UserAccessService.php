<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Changes account access while preserving the people referenced by store records. */
class UserAccessService
{
    public function change(User $actor, User $target, string $action): void
    {
        DB::transaction(function () use ($actor, $target, $action) {
            // A consistent lock order prevents two admins from disabling each other concurrently.
            $users = User::orderBy('id')->lockForUpdate()->get();
            $admin = $users->firstWhere('id', $actor->id);
            $user = $users->firstWhere('id', $target->id);
            abort_unless($admin && $admin->is_active && ! $admin->archived_at && $admin->hasRole('admin'), 403);
            abort_unless($user, 404);
            abort_if($user->id === $admin->id, 403, 'You cannot change your own account access.');

            if ($action === 'restore') {
                if ($user->archived_at) {
                    $user->archived_at = null;
                    $user->is_active = false;
                    $user->save();
                }

                return;
            }
            if ($user->archived_at) {
                throw ValidationException::withMessages(['account' => 'Restore this account before changing its access.']);
            }
            if ($user->is_active && $user->hasRole('admin') && $users->filter(
                fn (User $person) => $person->is_active && ! $person->archived_at && $person->hasRole('admin')
            )->count() <= 1) {
                throw ValidationException::withMessages(['account' => 'Keep at least one active administrator.']);
            }
            if ($action === 'archive') {
                $user->archived_at = now();
                $user->is_active = false;
                $user->remember_token = null;
            } else {
                $user->is_active = ! $user->is_active;
                if (! $user->is_active) {
                    $user->remember_token = null;
                }
            }
            $user->save();
        }, 5);
    }
}
