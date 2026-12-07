<x-guest-layout>
    <div class="sc-access-heading">
        <p class="sc-login-eyebrow">Style Scout PH · InvenPOS</p>
        <h1>Your store,<br>all together.</h1>
        <p>Keep sales, inventory, and your team connected. Sign in to start your day.</p>
    </div>
    <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="sc-login-submit block text-center">{{ auth()->check() ? 'Open dashboard' : 'Employee sign in' }}</a>
</x-guest-layout>
