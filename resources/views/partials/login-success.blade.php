@auth
    @if(session()->pull('login_success', false))
        <link rel="stylesheet" href="{{ asset('css/frontend/login-success.css') }}">
        <div class="sc-login-success" id="loginSuccess" role="status" aria-live="polite" aria-atomic="true">
            <svg class="sc-login-success-icon" viewBox="0 0 48 48" fill="none" aria-hidden="true">
                <circle cx="24" cy="24" r="21" />
                <path d="m14 24 7 7 13-14" />
            </svg>
            <div><strong>Login successful</strong><span>Welcome back. You’re signed in.</span></div>
            <button type="button" class="sc-login-success-close" aria-label="Dismiss login confirmation">×</button>
        </div>
        <script src="{{ asset('js/frontend/login-success.js') }}" defer></script>
    @endif
@endauth
