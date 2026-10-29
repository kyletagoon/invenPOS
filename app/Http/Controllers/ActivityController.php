<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ActivityController extends Controller
{
    public function index(Request $request, ActivityService $activity): View
    {
        $request->validate([
            'period'  => ['nullable', 'in:today,week,month'],
            'user_id' => ['nullable', 'exists:users,id'],
        ]);

        /** @var User $me */
        $me = Auth::user();
        $isAdmin = $me->hasRole('admin');

        // Employees only see themselves. Admins can pick anyone.
        $person = ($isAdmin && $request->filled('user_id'))
            ? User::findOrFail($request->input('user_id'))
            : $me;

        $period = $request->input('period', 'today');
        $to = now()->endOfDay();
        $from = match ($period) {
            'week'  => now()->subDays(6)->startOfDay(),
            'month' => now()->startOfMonth(),
            default => now()->startOfDay(),
        };

        return view('activity.index', [
            'person'  => $person,
            'period'  => $period,
            'from'    => $from,
            'to'      => $to,
            'isAdmin' => $isAdmin,
            'people'  => $isAdmin ? User::orderBy('name')->get(['id', 'name']) : collect(),
            'summary' => $activity->summary($person, $from, $to),
            'feed'    => $activity->feed($person, $from, $to),
        ]);
    }
}