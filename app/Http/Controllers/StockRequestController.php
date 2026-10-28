<?php

namespace App\Http\Controllers;

use App\Models\StockRequest;
use App\Models\User;
use App\Services\StockApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use RuntimeException;

class StockRequestController extends Controller
{
    public function __construct(private StockApprovalService $stock) {}

    public function index(): View
    {
        /** @var User $user */
        $user = Auth::user();
        $isAdmin = $user->hasRole('admin');

        $requests = StockRequest::with('product', 'requester', 'reviewer')
            ->when(! $isAdmin, fn ($q) => $q->where('requested_by', $user->id))
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")
            ->latest()
            ->paginate(15);

        return view('stock-requests.index', compact('requests', 'isAdmin'));
    }

    public function approve(StockRequest $stockRequest): RedirectResponse
    {
        /** @var User $admin */
        $admin = Auth::user();

        try {
            $this->stock->approve($stockRequest, $admin);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Request approved. The stock was updated.');
    }

    public function reject(Request $request, StockRequest $stockRequest): RedirectResponse
    {
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:255']]);

        /** @var User $admin */
        $admin = Auth::user();

        try {
            $this->stock->reject($stockRequest, $admin, $data['review_note'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Request rejected. The stock was not changed.');
    }
}