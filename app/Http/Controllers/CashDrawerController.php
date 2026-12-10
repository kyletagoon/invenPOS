<?php

namespace App\Http\Controllers;

use App\Models\CashOpening;
use App\Models\Remittance;
use App\Services\CashService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CashDrawerController extends Controller
{
    /** The opening balance window (first login of the day). */
    public function open(Request $request, CashService $cash): RedirectResponse
    {
        $data = $request->validateWithBag('opening', [
            'opening_amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'note'           => ['nullable', 'string', 'max:255'],
        ]);

        return DB::transaction(function () use ($data, $cash) {
            DB::table('cash_drawer_locks')->where('id', 1)->update(['id' => 1]);
            $today    = today();
            $amount   = round((float) $data['opening_amount'], 2);
            if ($opening = $cash->opening($today)) {
                return $this->alreadyOpened($opening);
            }
            $expected = $cash->expectedOpening($today);

            // A different amount needs a short reason
            if ($expected !== null && abs($amount - $expected) > 0.009 && blank($data['note'] ?? null)) {
                return back()->withInput()->withErrors(
                    ['note' => 'The amount is different from the expected cash. Please add a short note.'],
                    'opening'
                );
            }

            $opening = CashOpening::firstOrCreate(
                ['business_date' => $today->toDateString()],
                [
                    'expected_amount' => $expected,
                    'opening_amount'  => $amount,
                    'note'            => $data['note'] ?? null,
                    'user_id'         => Auth::id(),
                ]
            );

            if (! $opening->wasRecentlyCreated) {
                return $this->alreadyOpened($opening);
            }

            return back()->with('cash_status', 'Opening balance saved: ₱'.number_format($opening->opening_amount, 2));
        }, 5);
    }

    private function alreadyOpened(CashOpening $opening): RedirectResponse
    {
        return back()->with('cash_status', sprintf('Drawer already opened at ₱%s by %s at %s.',
            number_format($opening->opening_amount, 2), $opening->user?->name ?? 'staff',
            $opening->created_at->format('g:i A')));
    }

    /** Cash handed over to the owner or bank. */
    public function remit(Request $request, CashService $cash): RedirectResponse
    {
        $data = $request->validateWithBag('remit', [
            'request_id' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999'],
            'note'   => ['nullable', 'string', 'max:255'],
        ]);

        return DB::transaction(function () use ($request, $data, $cash) {
            // A write takes the drawer lock on both SQLite and MySQL, even before opening.
            DB::table('cash_drawer_locks')->where('id', 1)->update(['id' => 1]);
            $existing = Remittance::where('request_id', $data['request_id'])->first();
            $amount = (float) $data['amount'];
            if ($existing) {
                if ($existing->user_id != $request->user()->id || (float) $existing->amount !== $amount
                    || $existing->note !== ($data['note'] ?? null)) {
                    return back()->withErrors(['amount' => 'This form was already used. Refresh before entering another remittance.'], 'remit');
                }
                return back()->with('cash_status', 'This remittance was already recorded.');
            }

            $now = now();
            $onHand = $cash->figures($now)['on_hand'];
            if ($amount > $onHand + 0.009) {
                return back()->withInput()->withErrors([
                    'amount' => 'You cannot remit more than the cash left in the drawer (₱'.number_format(max($onHand, 0), 2).').',
                ], 'remit');
            }

            Remittance::create([
                'request_id' => $data['request_id'],
                'user_id' => $request->user()->id,
                'amount' => $amount,
                'note' => $data['note'] ?? null,
                'remitted_at' => $now,
            ]);

            return back()->with('cash_status', 'Remittance of ₱'.number_format($amount, 2).' recorded.');
        }, 5);
    }
}

