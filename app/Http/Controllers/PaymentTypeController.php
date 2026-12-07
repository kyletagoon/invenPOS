<?php

namespace App\Http\Controllers;

use App\Support\PaymentReference;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentTypeController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'payment_type' => ['required', 'string', 'max:40', 'regex:/\A[A-Za-z0-9][A-Za-z0-9 .&()\/-]*\z/'],
        ]);
        $name = preg_replace('/\s+/', ' ', trim($data['payment_type']));
        $key = PaymentReference::canonical('other', $name);
        $builtIn = ['OTHER'];
        if (in_array($key, $builtIn, true) || ! DB::table('payment_types')->insertOrIgnore(['name_key' => $key, 'name' => $name])) {
            return back()->withErrors(['payment_type' => 'That payment type is already available.'])->withInput();
        }

        return redirect()->route('dashboard')->with('payment_type_status', 'Mode of payment successfully added.');
    }

    public function destroy(string $key): RedirectResponse
    {
        DB::table('payment_types')->where('name_key', $key)->delete();

        return redirect()->route('dashboard')->with('payment_type_status', 'Payment type removed.');
    }
}
