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
            return back()->withErrors(['payment_type' => 'That payment type already exists. If archived, restore it instead.'])->withInput();
        }

        return redirect()->route('dashboard')->with('payment_type_status', 'Mode of payment successfully added.');
    }

    public function archive(string $key): RedirectResponse
    {
        $message = DB::transaction(function () use ($key) {
            $types = DB::table('payment_types')->orderBy('name_key')->lockForUpdate()->get();
            $type = $types->firstWhere('name_key', $key);
            abort_unless($type, 404);
            if ($type->archived_at !== null) {
                return 'Payment type is already archived.';
            }
            if ($types->whereNull('archived_at')->count() <= 1) {
                return null;
            }
            DB::table('payment_types')->where('name_key', $key)->update(['archived_at' => now()]);

            return 'Payment type archived. Previous payments are preserved.';
        }, 5);

        return redirect()->route('dashboard')->with('payment_types_tab', 'current')
            ->with($message ? 'payment_type_status' : 'payment_type_error', $message ?? 'Keep at least one payment type available.');
    }

    public function restore(string $key): RedirectResponse
    {
        abort_unless(DB::table('payment_types')->where('name_key', $key)->exists(), 404);
        DB::table('payment_types')->where('name_key', $key)->update(['archived_at' => null]);

        return redirect()->route('dashboard')->with('payment_types_tab', 'archive')
            ->with('payment_type_status', 'Payment type restored.');
    }

    public function destroy(string $key): RedirectResponse
    {
        return $this->archive($key);
    }
}
