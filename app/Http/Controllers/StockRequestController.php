<?php

namespace App\Http\Controllers;

use App\Contracts\StockReviewer;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\ProductApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use RuntimeException;

class StockRequestController extends Controller
{
    public function __construct(private StockReviewer $stock) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:all,pending,approved,rejected'],
            'kind' => ['nullable', 'in:all,product,addition,removal'],
        ]);
        $status = $filters['status'] ?? 'all';
        $kind = $filters['kind'] ?? 'all';
        /** @var User $user */
        $user = Auth::user();
        $isAdmin = $user->hasRole('admin');

        $scope = StockRequest::query()->when(! $isAdmin, fn ($q) => $q->where('requested_by', $user->id));
        $statusCounts = (clone $scope)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $requests = $scope->with('product', 'requester', 'reviewer')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($kind === 'product', fn ($q) => $q->where('is_new_product', true))
            ->when(in_array($kind, ['addition', 'removal'], true), fn ($q) => $q->where('is_new_product', false)
                ->where('quantity_change', $kind === 'addition' ? '>=' : '<', 0))
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")
            ->latest()
            ->paginate(15)->withQueryString();

        return view('stock-requests.index', compact('requests', 'isAdmin', 'status', 'kind', 'statusCounts'));
    }

    public function approve(Request $request, StockRequest $stockRequest, ProductApprovalService $products): RedirectResponse
    {
        /** @var User $admin */
        $admin = Auth::user();

        try {
            if ($stockRequest->is_new_product) {
                $products->approve($stockRequest, $admin, $request->only(['selling_price', 'cost_price', 'quantity', 'reorder_level', 'approval_note']));
            } else {
                $this->stock->approve($stockRequest, $admin);
            }
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $stockRequest->is_new_product ? 'Product approved. Price and starting stock were saved; it is now available in POS.' : 'Request approved. The stock was updated.');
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
