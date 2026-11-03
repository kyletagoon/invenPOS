<?php

namespace App\Http\Controllers;

use App\Models\CashOpening;
use App\Models\Remittance;
use App\Services\CashService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CashDrawerController extends Controller
{
    /** The opening balance window (first login of the day). */
    public function open(Request $request, CashService $cash): RedirectResponse
    {
        $data = $request->validateWithBag('opening', [
            'opening_amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'note'           => ['nullable', 'string', 'max:255'],
        ]);

        $today    = today();
        $amount   = round((float) $data['opening_amount'], 2);
        $expected = $cash->expectedOpening($today);

        // A different amount needs a short reason
        if ($expected !== null && abs($amount - $expected) > 0.009 && blank($data['note'] ?? null)) {
            return back()->withInput()->withErrors(
                ['note' => 'The amount is different from the expected cash. Please add a short note.'],
                'opening'
            );
        }

        CashOpening::firstOrCreate(
            ['business_date' => $today->toDateString()],
            [
                'expected_amount' => $expected,
                'opening_amount'  => $amount,
                'note'            => $data['note'] ?? null,
                'user_id'         => Auth::id(),
            ]
        );

        return back()->with('cash_status', 'Opening balance saved: ₱' . number_format($amount, 2));
    }

    /** Cash handed over to the owner or bank. */
    public function remit(Request $request, CashService $cash): RedirectResponse
    {
        $data = $request->validateWithBag('remit', [
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'note'   => ['nullable', 'string', 'max:255'],
        ]);

        $amount = round((float) $data['amount'], 2);
        $onHand = $cash->figures(today())['on_hand'];

        if ($amount > $onHand + 0.009) {
            return back()->withInput()->withErrors(
                ['amount' => 'You cannot remit more than the cash left in the drawer (₱' . number_format(max($onHand, 0), 2) . ').'],
                'remit'
            );
        }

        Remittance::create([
            'user_id'     => Auth::id(),
            'amount'      => $amount,
            'note'        => $data['note'] ?? null,
            'remitted_at' => now(),
        ]);

        return back()->with('cash_status', 'Remittance of ₱' . number_format($amount, 2) . ' recorded.');
    }
}