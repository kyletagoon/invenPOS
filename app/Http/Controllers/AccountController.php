<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AccountController extends Controller
{
    /** Colours people can pick for their initials avatar. */
    public const COLORS = ['#212529', '#B5483F', '#198754', '#0d6efd', '#6f42c1', '#fd7e14', '#0aa2c0', '#d63384'];

    public function index(): View
    {
        return view('account.index');
    }

    /** Username and email. Changing the email asks for the current password. */
    public function details(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validateWithBag('details', [
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('users', 'username')->ignore($user->id)],
            'email'    => ['nullable', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['nullable', 'string'],
        ], [
            'username.regex' => 'Use letters, numbers, dot, dash or underscore only. No spaces.',
        ]);

        $newEmail     = trim((string) ($data['email'] ?? '')) ?: null;
        $emailChanged = $newEmail !== ($user->email ?: null);

        if ($emailChanged && ! Hash::check((string) ($data['current_password'] ?? ''), $user->password)) {
            return back()->withInput()->withErrors(
                ['current_password' => 'Enter your current password to change your email.'], 'details'
            );
        }

        $user->forceFill(['username' => $data['username'], 'email' => $newEmail])->save();

        return back()->with('account_status', 'Your details were saved.');
    }

    public function password(Request $request): RedirectResponse
    {
        $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password'         => ['required', 'confirmed', Password::defaults()],
        ], [
            'current_password.current_password' => 'The current password is not correct.',
        ]);

        $request->user()->forceFill(['password' => Hash::make($request->input('password'))])->save();

        return back()->with('account_status', 'Your password was changed.');
    }

    public function avatar(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validateWithBag('avatar', [
            'avatar_style' => ['required', Rule::in(['initials', 'photo'])],
            'avatar_color' => ['required', Rule::in(self::COLORS)],
            'photo'        => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'photo.max' => 'The photo must be 2 MB or smaller.',
        ]);

        $path = $user->avatar_path;

        if ($request->boolean('remove_photo')) {
            if ($path) Storage::disk('public')->delete($path);
            $path = null;
        }

        if ($request->hasFile('photo')) {
            if ($path) Storage::disk('public')->delete($path);
            $path = $request->file('photo')->store('avatars', 'public');
        }

        $style = $data['avatar_style'];
        if ($style === 'photo' && ! $path) {
            return back()->withErrors(['photo' => 'Choose a photo first, or pick the initials style.'], 'avatar');
        }

        $user->forceFill([
            'avatar_path'  => $path,
            'avatar_style' => $style,
            'avatar_color' => $data['avatar_color'],
        ])->save();

        return back()->with('account_status', 'Your profile picture was saved.');
    }

    public function theme(Request $request): JsonResponse
    {
        $data = $request->validate(['theme' => ['required', Rule::in(['light', 'dark'])]]);
        $request->user()->forceFill(['theme' => $data['theme']])->save();

        return response()->json(['theme' => $data['theme']]);
    }
}