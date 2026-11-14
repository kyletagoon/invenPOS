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
                       onchange="document.getElementById('pw').type = document.getElementById('pw2').type = this.checked ? 'text' : 'password'">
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

<style>
    .password-setup-page {max-width:640px;margin:30px auto 40px;}
    .password-setup-card {padding:36px;background:var(--bs-body-bg,#fff);border:1px solid var(--bs-border-color,#e3e6ea);border-radius:18px;box-shadow:0 10px 36px rgba(30,35,40,.07);}
    .password-setup-header {display:flex;align-items:center;gap:14px;margin-bottom:14px;}
    .password-setup-icon {width:52px;height:52px;flex:0 0 52px;display:grid;place-items:center;border-radius:14px;background:rgba(181,72,63,.11);color:var(--bs-danger-text-emphasis,#b5483f);}
    .password-setup-eyebrow {margin:0 0 4px;font-size:.73rem;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--bs-secondary-color,#6c757d);}
    .password-setup-header h1 {margin:0;font-size:1.65rem;font-weight:700;letter-spacing:-.035em;}
    .password-setup-description {color:var(--bs-secondary-color,#6c757d);line-height:1.6;margin-bottom:26px;font-size:.95rem;}
    .password-setup-card .form-label {font-size:.86rem;font-weight:600;}
    .password-setup-card .form-control {min-height:48px;border-radius:9px;font-size:.94rem;}
    .password-setup-card .form-control:focus {border-color:#b5483f;box-shadow:0 0 0 .2rem rgba(181,72,63,.15);}
    .password-setup-visibility {font-size:.85rem;margin:0 0 20px;}
    .password-setup-requirements {padding:16px 18px;margin:0 0 24px;background:var(--bs-tertiary-bg,#f8f9fa);border:1px solid var(--bs-border-color,#e9ecef);border-radius:11px;}
    .password-setup-requirements .password-rules {margin:0;}
    .password-setup-requirements .password-rules-title {margin-bottom:10px;}
    .password-setup-submit {display:flex;align-items:center;justify-content:center;gap:10px;width:100%;min-height:48px;border-radius:9px;font-weight:600;background:#b5483f;border-color:#b5483f;color:#fff;}
    .password-setup-submit:hover {background:#993c35;border-color:#993c35;color:#fff;}
    .password-setup-submit:focus-visible {outline:3px solid #b5483f;outline-offset:3px;}
    .password-setup-footer {display:flex;justify-content:center;align-items:baseline;flex-wrap:wrap;gap:6px;margin-top:22px;font-size:.84rem;color:var(--bs-secondary-color,#6c757d);}
    .password-setup-footer .btn-link {font-size:inherit;color:inherit;text-underline-offset:3px;}
    @media (max-width:575.98px) {
        .password-setup-page {margin-top:18px;}
        .password-setup-card {padding:24px 20px;border-radius:14px;}
        .password-setup-header {gap:11px;}
        .password-setup-header h1 {font-size:1.35rem;}
        .password-setup-icon {width:44px;height:44px;flex-basis:44px;border-radius:12px;}
        .password-setup-requirements {padding:14px;}
    }
</style>
@endsection
