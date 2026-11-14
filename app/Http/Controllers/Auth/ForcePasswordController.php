<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class ForcePasswordController extends Controller
{
    public function edit(Request $request)
    {
        if (! $request->user()->must_change_password) {
            return redirect()->route('account.index');
        }

        return view('auth.force-password');
    }

    public function update(Request $request)
    {
        abort_unless($request->user()->must_change_password, 403);

        $request->validate([
            'password' => [
                'required',
                'confirmed',
                Password::min(8)->mixedCase()->numbers()->symbols(),
            ],
        ], [
            'password.min' => 'The password must be at least 8 characters.',
            'password.mixed' => 'The password must have at least one uppercase and one lowercase letter.',
            'password.numbers' => 'The password must have at least one number.',
            'password.symbols' => 'The password must have at least one special character (for example ! @ # $ %).',
        ]);

        $user = User::findOrFail(Auth::id());

        if (Hash::check($request->password, $user->password)) {
            return back()->withErrors(['password' => 'Your new password must be different from your PIN.']);
        }

        $user->password = $request->password; // hashed by the model cast
        $user->must_change_password = false;
        $user->save();

        return redirect()->route('dashboard')->with('status', 'Password updated. Welcome!');
    }
}
