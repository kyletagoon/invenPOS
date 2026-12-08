<?php

namespace App\Http\Controllers;

use App\Services\DashboardDataService;
use App\Services\DashboardSalesOverview;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardDataService $dashboard, DashboardSalesOverview $overview): View|JsonResponse
    {
        $isAdmin = $request->user()->hasRole('admin');
        if ($request->boolean('sales_chart')) {
            abort_unless($isAdmin, 403);
        }

        $filters = [];
        if ($isAdmin) {
            $validator = Validator::make($request->query(), [
                'sales_period' => ['nullable', 'in:week,month,year,custom'],
                'sales_from' => ['exclude_unless:sales_period,custom', 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
                'sales_to' => ['exclude_unless:sales_period,custom', 'required', 'date_format:Y-m-d', 'after_or_equal:sales_from', 'before_or_equal:today'],
            ]);
            $validator->after(function ($validator) use ($request) {
                if ($validator->errors()->isNotEmpty() || $request->query('sales_period') !== 'custom') {
                    return;
                }
                if (Carbon::parse($request->query('sales_from'))->diffInDays(Carbon::parse($request->query('sales_to'))) > 365) {
                    $validator->errors()->add('sales_to', 'Choose a range of up to 366 days.');
                }
            });
            $filters = $validator->validate();
        }
        if ($request->boolean('sales_chart')) {
            return response()->json($overview->for($filters));
        }

        return view('dashboard', $dashboard->for($request->user(), $filters));
    }
}
