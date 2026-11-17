@extends('layouts.bootstrap')
@section('title', 'Create your password')

@section('content')
<div class="password-setup-page">
    <article class="password-setup-card" aria-labelledby="password-setup-title">
        <header class="password-setup-header">
            <div class="password-setup-icon" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="5" y="10" width="14" height="11" rx="3"/>
                    <path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/>
                </svg>
            </div>
            <div>
                <p class="password-setup-eyebrow">Account setup</p>
                <h1 id="password-setup-title">Create your password</h1>
            </div>
        </header>
        <p class="password-setup-description">Replace your temporary PIN with a password you’ll use to sign in.</p>

        <form method="POST" action="{{ route('account.password.update') }}">
            @csrf
            @method('PUT')

            <div class="row g-3 mb-3">
                <div class="col-sm-6">
                    <label for="pw" class="form-label">New password</label>
                    <input id="pw" type="password" name="password" autocomplete="new-password"
                           placeholder="Enter a new password"
                           class="form-control @error('password') is-invalid @enderror" required autofocus>
                    @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-6">
                    <label for="pw2" class="form-label">Confirm password</label>
                    <input id="pw2" type="password" name="password_confirmation" autocomplete="new-password"
                           placeholder="Re-enter your password" class="form-control" required>
                </div>
            </div>

            <div class="form-check password-setup-visibility">
                <input class="form-check-input" type="checkbox" id="showPw"
                       data-change="password-visibility">
                <label class="form-check-label" for="showPw">Show passwords</label>
            </div>

            <div class="password-setup-requirements">
                <x-password-rules password-id="pw" confirmation-id="pw2" :rules="\App\Support\PasswordPolicy::initial()->appliedRules()" />
            </div>

            <button type="submit" class="btn password-setup-submit">
                Save and continue
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M5 12h14m-6-6 6 6-6 6"/>
                </svg>
            </button>
        </form>

        <div class="password-setup-footer">
            <span>Need to switch accounts?</span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn btn-link p-0">Log out</button>
            </form>
        </div>
    </article>
</div>

<link rel="stylesheet" href="{{ asset('css/frontend/auth-force-password.css') }}">
@endsection
