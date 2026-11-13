<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\DamagedItem;
use App\Models\Product;
use App\Models\User;
use App\Contracts\StockAdjuster;
use App\Contracts\StockRequestSubmitter;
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

    public function index(): View
    {
        return view('damaged.index', [
            'items'      => DamagedItem::with('product', 'user')->latest('received_date')->latest('id')->paginate(15),
            'products'   => Product::orderBy('p_name')->get(['id', 'p_name', 'p_quantity']),
            'categories' => Category::whereNull('parent_id')->with('children')->orderBy('category_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id'             => ['nullable', 'exists:products,id'],
            'new_product_name'       => ['nullable', 'string', 'max:100'],
            'new_product_category_id'=> ['nullable', 'exists:categories,id'],
            'quantity'               => ['required', 'integer', 'min:1', 'max:100000'],
            'reason'                 => ['required', 'string', 'max:200'],
            'custom_reason'          => ['nullable', 'string', 'max:200'],
            'received_date'          => ['required', 'date', 'before_or_equal:today'],
            'stock_action'           => ['required', 'in:log_only,deduct'],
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
                if (!empty($data['new_product_name'])) {
                    $product = Product::create([
                        'p_name'        => $data['new_product_name'],
                        'category_id'   => $data['new_product_category_id'] ?? null,
                        'p_quantity'    => 0, 
                        'cost_price'    => 0,
                        'selling_price' => 0,
                        'is_active'     => true,
                    ]);
                    $shouldDeduct = false; // Force "Log Only" for new items
                } else {
                    $product = Product::findOrFail($data['product_id']);
                    $shouldDeduct = $data['stock_action'] === 'deduct';
                }

                $finalReason = $data['reason'];
                if ($finalReason === 'Other' && !empty($data['custom_reason'])) {
                    $finalReason = $data['custom_reason'];
                }

                $status = 'logged';
                if ($shouldDeduct) {
                    $status = $isAdmin ? 'deducted' : 'pending';
                }

                $item = DamagedItem::create([
                    'product_id'    => $product->id,
                    'user_id'       => $user->id,
                    'quantity'      => $data['quantity'],
                    'reason'        => $finalReason,
                    'status'        => $status,
                    'received_date' => $data['received_date'],
                ]);

                $item->status = $status;
                $item->save();

                if ($shouldDeduct) {
                    $note = 'Damaged item: ' . $finalReason;

                    if ($isAdmin) {
                        $this->adjuster->applyDirect($product, $user, -(int) $data['quantity'], $note);
                        $message = 'Item recorded and removed from stock.';
                    } else {
                        $this->submitter->submit($product, $user, -(int) $data['quantity'], $note);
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

    public function destroy(Request $request, DamagedItem $damagedItem): RedirectResponse
    {
        // FIXED: Passing Request and using $request->user() to remove the red underline
        if (!$request->user() || !$request->user()->hasRole('admin')) {
            return back()->with('error', 'Only admins can delete records.');
        }

        $damagedItem->delete();

        return redirect()->route('damaged.index')->with('status', 'Record deleted successfully.');
    }
}