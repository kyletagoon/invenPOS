<x-guest-layout>
    <div class="sc-access-heading">
        <p class="sc-login-eyebrow">Employee access</p>
        <h1>Welcome back</h1>
        <p>Enter the username and PIN or password provided by your administrator.</p>
    </div>
    <x-auth-session-status class="mb-4" :status="session('status')" />
    @if(session('error'))
        <div class="sc-login-error" role="alert">{{ session('error') }}</div>
    @endif
    <div id="loginConnectionError" class="hidden sc-login-error" role="alert"></div>
    <form method="POST" action="{{ route('login') }}" id="loginForm" data-session-url="{{ route('login.session') }}">
        @csrf
        <div class="sc-login-field">
            <label for="username">Username</label>
            <input id="username" type="text" name="username" value="{{ old('username') }}" required autofocus autocomplete="username" placeholder="Enter your username" @if($errors->has('username')) aria-invalid="true" aria-describedby="username-error" @endif>
            <div id="username-error"><x-input-error :messages="$errors->get('username')" /></div>
        </div>
        <div class="sc-login-field">
            <label for="password">PIN / Password</label>
            <div class="sc-password-field">
                <input id="password" type="password" name="password" required autocomplete="current-password" placeholder="Enter your PIN or password" @if($errors->has('password')) aria-invalid="true" aria-describedby="password-error" @endif>
                <button type="button" id="togglePassword" aria-label="Show password" aria-pressed="false">Show</button>
            </div>
            <div id="password-error"><x-input-error :messages="$errors->get('password')" /></div>
        </div>
        <label class="sc-remember" for="remember_me"><input id="remember_me" type="checkbox" name="remember"> Remember me</label>
        <button type="submit" class="sc-login-submit">Log in</button>
        <p class="sc-login-account">Need an account? Ask your administrator.</p>
        <p class="sc-login-help">Forgot your PIN or password? Ask your store administrator to reset it.</p>
    </form>
    @vite('resources/js/login.js')
    <script src="{{ asset('js/frontend/login-visibility.js') }}"></script>
</x-guest-layout>
