<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /** Keep a login form usable when its original session has expired. */
    public function sessionToken(Request $request): JsonResponse
    {
        return response()->json([
            'token' => $request->session()->token(),
            'authenticated' => Auth::check(),
            'redirect' => route('dashboard', absolute: false),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        $user = $request->user();
        $user->last_login_at = now();
        $user->save();

        $request->session()->regenerate();
        $request->session()->put('login_success', true);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return $request->boolean('session_expired') ? redirect()->route('login') : redirect('/');
    }
}
