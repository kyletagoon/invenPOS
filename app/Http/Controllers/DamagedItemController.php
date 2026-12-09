<?php

namespace App\Http\Controllers;

use App\Contracts\StockAdjuster;
use App\Contracts\StockRequestSubmitter;
use App\Models\Category;
use App\Models\DamagedItem;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use App\Notifications\DamagedItemPulled;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;
use RuntimeException;

class DamagedItemController extends Controller
{
    public function __construct(
        private StockAdjuster $adjuster,
        private StockRequestSubmitter $submitter,
    ) {}

    public function index(Request $request): View
    {
        $request->validate(['tab' => ['nullable', 'in:current,archive']]);
        $archived = $request->query('tab') === 'archive';
        abort_if($archived && ! $request->user()->hasRole('admin'), 403);

        return view('damaged.index', [
            'archived' => $archived,
            'items' => DamagedItem::with('product', 'user')->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))->latest('received_date')->latest('id')->paginate(15)->withQueryString(),
            'products' => Product::current()->orderBy('p_name')->get(['id', 'p_name', 'p_quantity', 'sku', 'barcode']),
            'categories' => Category::current()->orderBy('category_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['nullable', 'exists:products,id'],
            'new_product_name' => ['nullable', 'string', 'max:100'],
            'new_product_category_id' => ['nullable', \Illuminate\Validation\Rule::exists('categories', 'id')->whereNull('archived_at')],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'reason' => ['required', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:200'],
            'custom_reason' => ['required_if:reason,Other', 'nullable', 'string', 'max:200'],
            'received_date' => ['required', 'date', 'before_or_equal:today'],
            'stock_action' => ['required', 'in:log_only,deduct'],
        ]);

        if (empty($data['product_id']) && empty($data['new_product_name'])) {
            return back()->withInput()->with('error', 'Please select a product or type a new product name.');
        }

        /** @var User $user */
        $user = Auth::user();
        $isAdmin = $user->hasRole('admin');
        $message = 'Recorded successfully.';

        try {
            $damagedItem = DB::transaction(function () use (&$message, $data, $user, $isAdmin) {

                // Get or Create the Product
                if (! empty($data['new_product_name'])) {
                    Category::ensureCurrent([$data['new_product_category_id'] ?? null], 'new_product_category_id');
                    $product = Product::create([
                        'p_name' => $data['new_product_name'],
                        'category_id' => $data['new_product_category_id'] ?? null,
                        'p_quantity' => 0,
                        'cost_price' => 0,
                        'selling_price' => 0,
                        'is_active' => $isAdmin,
                    ]);
                    if (! $isAdmin) {
                        $approval = $this->submitter->submit($product, $user, 0, 'New product from damage log: admin pricing approval required.');
                        $approval->update(['is_new_product' => true]);
                    }
                    $shouldDeduct = false; // Force "Log Only" for new items
                } else {
                    $product = Product::current()->findOrFail($data['product_id']);
                    $shouldDeduct = $data['stock_action'] === 'deduct';
                }

                $finalReason = $data['reason'];
                if ($finalReason === 'Other' && ! empty($data['custom_reason'])) {
                    $finalReason = $data['custom_reason'];
                }

                $status = 'logged';
                if ($shouldDeduct) {
                    $status = $isAdmin ? 'deducted' : 'pending';
                }

                $item = DamagedItem::create([
                    'product_id' => $product->id,
                    'user_id' => $user->id,
                    'quantity' => $data['quantity'],
                    'reason' => $finalReason,
                    'notes' => $data['notes'] ?? null,
                    'status' => $status,
                    'received_date' => $data['received_date'],
                ]);

                if ($shouldDeduct) {
                    $note = 'Damaged item: '.$finalReason;

                    if ($isAdmin) {
                        $this->adjuster->applyDirect($product, $user, -(int) $data['quantity'], $note);
                        $message = 'Item recorded and removed from stock.';
                    } else {
                        $stockRequest = $this->submitter->submit($product, $user, -(int) $data['quantity'], $note);
                        $item->stock_request_id = $stockRequest->id;
                        $item->save();
                        $message = 'Item recorded. Removal sent to admin for approval.';
                    }
                } else {
                    $message = 'Item logged successfully (Stock was not changed).';
                }

                return $item;
            });

            if ($damagedItem && (in_array($damagedItem->status, ['deducted', 'pending']) || in_array($damagedItem->reason, ['Defective on Arrival', 'Return to Supplier']))) {
                $admins = User::role('admin')->get();
                Notification::send($admins, new DamagedItemPulled($damagedItem, $damagedItem->status !== 'logged'));
            }

        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('damaged.index')->with('status', $message);
    }

    public function archive(Request $request, DamagedItem $damagedItem): RedirectResponse
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        return DB::transaction(function () use ($damagedItem) {
            $item = DamagedItem::lockForUpdate()->findOrFail($damagedItem->id);
            if ($item->status === 'pending' || ($item->stock_request_id && StockRequest::whereKey($item->stock_request_id)->where('status', 'pending')->exists())) {
                return back()->with('error', 'Review the pending stock request before archiving this record.');
            }
            if (! $item->archived_at) {
                $item->archived_at = now();
                $item->save();
            }

            return back()->with('status', 'Record archived. Stock and financial history are unchanged.');
        });
    }

    public function restore(Request $request, DamagedItem $damagedItem): RedirectResponse
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $damagedItem->archived_at = null;
        $damagedItem->save();

        return back()->with('status', 'Record restored. Stock has not changed.');
    }

    public function destroy(Request $request, DamagedItem $damagedItem): RedirectResponse
    {
        return $this->archive($request, $damagedItem);
    }
}
