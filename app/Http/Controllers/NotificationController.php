<?php

namespace App\Http\Controllers;

use App\Bell\BellService;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function index(BellService $bell): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();

        return response()->json($bell->for($user));
    }

    /** Called when the bell is opened. */
    public function seen(): JsonResponse
    {
        User::whereKey(Auth::id())->update(['notifications_seen_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
