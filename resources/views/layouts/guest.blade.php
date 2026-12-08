<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Employee access · Style Scout InvenPOS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/frontend/login.css') }}">
    <link rel="stylesheet" href="{{ asset('css/frontend/view-utilities.css') }}">
    <link rel="stylesheet" href="{{ asset('css/frontend/input-fields.css') }}">
    <script src="{{ asset('js/frontend/text-fields.js') }}" defer></script>
</head>
<body class="sc-login{{ request()->routeIs('login') ? ' sc-login-page' : (request()->is('/') ? ' sc-welcome-page' : '') }}">
    <a class="sc-login-skip" href="#access-form">Skip to sign in</a>
    <div class="sc-login-layout">
        <aside class="sc-login-story" aria-label="Style Scout PH">
            <a href="{{ route('login') }}" class="sc-brand" aria-label="Style Scout PH home"><x-frontend.brand /></a>
            <div class="sc-login-intro">
                <p class="sc-login-eyebrow">Retail management, refined</p>
                <h2>Run your store<br>with clarity.</h2>
                <p>Inventory, sales, and checkout—brought together for the team at Style Scout PH.</p>
            </div>
            <p class="sc-login-footer">Style Scout PH · InvenPOS</p>
        </aside>
        <main class="sc-login-main" id="access-form" tabindex="-1">
            <div class="sc-login-form">{{ $slot }}</div>
        </main>
    </div>
</body>
</html>
