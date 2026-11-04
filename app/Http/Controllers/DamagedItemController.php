<?php

namespace App\Http\Controllers;

use App\Models\DamagedItem;
use App\Models\Product;
use App\Models\User;
use App\Contracts\StockAdjuster;
use App\Contracts\StockRequestSubmitter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
            'items'    => DamagedItem::with('product', 'user')->latest('received_date')->latest('id')->paginate(15),
            'products' => Product::orderBy('p_name')->get(['id', 'p_name', 'p_quantity']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id'    => ['required', 'exists:products,id'],
            'quantity'      => ['required', 'integer', 'min:1', 'max:100000'],
            'reason'        => ['nullable', 'string', 'max:200'],
            'received_date' => ['required', 'date', 'before_or_equal:today'],
            'deduct_stock'  => ['nullable', 'boolean'],
        ]);

        /** @var User $user */
        $user = Auth::user();
        $product = Product::findOrFail($data['product_id']);
        $deduct = (bool) ($data['deduct_stock'] ?? false);
        $isAdmin = $user->hasRole('admin');
        $message = 'Damaged item recorded.';

        try {
            DB::transaction(function () use (&$message, $data, $user, $product, $deduct, $isAdmin) {
                $reason = trim((string) ($data['reason'] ?? ''));
                $suffix = '';

                if ($deduct) {
                    $suffix = $isAdmin ? ' (removed from stock)' : ' (stock removal waiting for approval)';
                }

                DamagedItem::create([
                    'product_id'    => $product->id,
                    'user_id'       => $user->id,
                    'quantity'      => $data['quantity'],
                    'reason'        => Str::limit($reason . $suffix, 255, ''),
                    'received_date' => $data['received_date'],
                ]);

                if (! $deduct) {
                    return;
                }

                $note = 'Damaged item' . ($reason !== '' ? ': ' . $reason : '');

                if ($isAdmin) {
                    $this->adjuster->applyDirect($product, $user, -(int) $data['quantity'], $note);
                    $message = 'Damaged item recorded and removed from stock.';
                } else {
                    $this->submitter->submit($product, $user, -(int) $data['quantity'], $note);
                    $message = 'Damaged item recorded. The stock removal was sent to an admin for approval.';
                }
            });
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('damaged.index')->with('status', $message);
    }
}