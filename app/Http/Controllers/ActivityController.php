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
            'period'  => ['nullable', 'in:today,week,month,3_months,6_months,this_year,all_time'],
            'user_id' => ['nullable', 'string'],
        ]);

        /** @var User $me */
        $me = Auth::user();
        $isAdmin = $me->hasRole('admin');

        // Determine which person to show
        $person = $me; 
        if ($isAdmin) {
            $selected = $request->input('user_id', 'all');
            if ($selected !== 'all') {
                $person = User::findOrFail($selected);
            } else {
                $person = null; // Null means ALL employees
            }
        }

        $period = $request->input('period', 'today');
        $to = now()->endOfDay();
        
        $from = match ($period) {
            'week'       => now()->subDays(6)->startOfDay(),
            'month'      => now()->startOfMonth(),
            '3_months'   => now()->subMonths(3)->startOfMonth(),
            '6_months'   => now()->subMonths(6)->startOfMonth(),
            'this_year'  => now()->startOfYear(),
            'all_time'   => now()->subYears(10)->startOfDay(),
            default      => now()->startOfDay(),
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