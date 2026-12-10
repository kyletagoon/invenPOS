<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityService;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ActivityController extends Controller
{
    public function index(Request $request, ActivityService $activity): View
    {
        $request->validate([
            'period' => ['nullable', 'in:today,week,month,last_month,3_months,6_months,this_year,all_time'],
            'user_id' => ['nullable', 'string'],
        ]);

        /** @var User $me */
        $me = Auth::user();
        $isAdmin = $me->hasRole('admin');

        // Determine which person to show
        $person = $me;
        if ($isAdmin) {
            $selected = $request->input('user_id') ?? 'all';
            if ($selected !== 'all') {
                $person = User::findOrFail($selected);
            } else {
                $person = null; // Null means ALL employees
            }
        }

        $period = $request->input('period') ?? 'today';
        [$from, $to] = ReportPeriod::range($period);

        $events = $activity->feed($person, $from, $to, viewerIsAdmin: $isAdmin);
        $page = max(1, (int) $request->input('page', 1));
        $feed = new LengthAwarePaginator($events->forPage($page, 50)->values(), $events->count(), 50, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        return view('activity.index', [
            'person' => $person,
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'isAdmin' => $isAdmin,
            'people' => $isAdmin ? User::orderBy('name')->get(['id', 'name']) : collect(),
            'summary' => $activity->summary($person, $from, $to),
            'feed' => $feed,
        ]);
    }
}
