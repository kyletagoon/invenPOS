<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\ReportService;

class DashboardController extends Controller
{
    public function index(ReportService $reports)
    {
        return view('dashboard', [
            'today'         => $reports->summary(now()->startOfDay(), now()->endOfDay()),
            'week'          => $reports->lastDays(7),
            'stockUnits'    => (int) Product::where('is_active', true)->sum('p_quantity'),
            'lowStockTotal' => Product::lowStock()->count(),
            'lowStock'      => Product::lowStock()->with('category')->orderBy('p_quantity')->limit(5)->get(),
        ]);
    }
}