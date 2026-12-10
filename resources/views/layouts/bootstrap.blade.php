<!DOCTYPE html>
<html lang="en" data-bs-theme="{{ auth()->check() ? (auth()->user()->theme ?: 'light') : 'light' }}">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
{{-- SESSION TIMEOUT & FETCH INTERCEPTOR --}}
@php
$frontend_session = [
    'loginUrl' => route('login')
];
@endphp
<script type="application/json">@json($frontend_session)</script>
<script src="{{ asset('js/frontend/session.js') }}"></script>
    @vite('resources/js/unsaved-changes.js')
    <title>@yield('title', 'InvenPOS') - InvenPOS</title>
    @auth
    @php
$frontend_theme_init = [
    'storageKey' => 'invenpos_theme_'.auth()->id()
];
@endphp
<script type="application/json">@json($frontend_theme_init)</script>
<script src="{{ asset('js/frontend/theme-init.js') }}"></script>
    @endauth
    <link href="{{ asset('vendor/bootstrap/5.3.3/bootstrap.min.css') }}" rel="stylesheet">
     @auth @include('partials.back-guard') @endauth
    <link rel="stylesheet" href="{{ asset('css/dark-fix.css') }}">
    <link rel="stylesheet" href="{{ asset('css/frontend/theme.css') }}">
    <link rel="stylesheet" href="{{ asset('css/frontend/view-utilities.css') }}">
    <link rel="stylesheet" href="{{ asset('css/frontend/input-fields.css') }}">
    <link rel="stylesheet" href="{{ asset('css/frontend/responsive.css') }}">
    <script src="{{ asset('js/frontend/text-fields.js') }}" defer></script>
</head>
<body class="sc-app" data-page="{{ request()->route()?->getName() }}">
@include('partials.login-success')
@php
    $lowStockCount = $lowStockCount ?? 0;

    $isAdminUser = auth()->check() && auth()->user()->hasRole('admin');
    $pendingRequests = $isAdminUser ? \App\Models\StockRequest::where('status', 'pending')->count() : 0;
    $showBell = auth()->check() && ! auth()->user()->must_change_password;
    $showSidebar = auth()->check() && ! request()->routeIs('account.password.edit');
    $scanJs = public_path('js/invenscan.js');
    $scanVersion = file_exists($scanJs) ? filemtime($scanJs) : 1;

@endphp
<a class="sc-skip-link" href="#main-content">Skip to content</a>
@if ($showSidebar) @include('partials.frontend.sidebar') @endif
<div class="sc-workspace">
<header class="sc-topbar d-print-none">
    <div class="d-flex align-items-center gap-3">
        @if ($showSidebar)
        <button type="button" class="btn btn-outline-secondary d-xl-none" data-bs-toggle="offcanvas" data-bs-target="#appSidebar" aria-controls="appSidebar" aria-label="Open navigation">☰</button>
        @endif
        <div class="sc-eyebrow">Style Scout PH · InvenPOS</div>
    </div>
    <div class="sc-topbar-actions">
            @if ($showBell)
            <button type="button" class="btn btn-outline-secondary btn-sm sc-remit" data-bs-toggle="modal" data-bs-target="#remitModal">Remit cash</button>

            <div class="dropdown me-3" id="bellWrap">
                <button type="button" id="bellBtn" class="sc-bell position-relative"
                        aria-label="Notifications" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Notifications">
                    <img src="{{ asset('images/ui/bell.svg') }}" alt="">
                    <span id="bellBadge" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger d-none">0</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end p-0 shadow sc-notification-menu" data-bs-theme="{{ auth()->user()->theme ?: 'light' }}">
                    <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
                        <strong class="fs-6">Notifications</strong>
                    </div>
                    <div id="bellList" class="sc-notification-list"></div>
                    <a class="dropdown-item text-center text-primary py-2 border-top fw-semibold" href="{{ route('low-stock.index') }}">See all low stock</a>
                </div>
            </div>
            @endif

            @auth
            <div class="dropdown">
                <button type="button" class="btn p-0 border-0 d-flex align-items-center gap-2 sc-account-button" data-bs-toggle="dropdown" aria-expanded="false" title="Account">
                    @include('partials.avatar', ['user' => auth()->user(), 'size' => 36])
                    <span class="d-none d-sm-inline small sc-account-copy">{{ auth()->user()->name }}<small>{{ $isAdminUser ? 'Admin' : 'Staff' }}</small></span><img src="{{ asset('images/ui/down.svg') }}" alt="">
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow view-min-width-230px"  data-bs-theme="{{ auth()->user()->theme ?: 'light' }}">
                    <li class="px-3 py-2">
                        <div class="fw-semibold">{{ auth()->user()->name }}</div>
                        <div class="small text-muted">{{ '@' . auth()->user()->username }}</div>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    @if (! auth()->user()->must_change_password)
                        <li><a class="dropdown-item" href="{{ route('account.index') }}">Account settings</a></li>
                        @if ($showBell)
                            <li class="d-sm-none"><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#remitModal">Remit cash</button></li>
                        @endif
                    @endif
                    <li><button type="button" class="dropdown-item" data-theme-toggle>Switch mode</button></li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="dropdown-item text-danger">Log out</button>
                        </form>
                    </li>
                </ul>
            </div>
            @endauth
    </div>
</header>

@include('partials.unsaved-warning')
<main class="sc-main container-fluid" id="main-content" tabindex="-1">
    @if (session('cash_status'))
        <div class="alert alert-success alert-dismissible fade show">
            {{ session('cash_status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @includeWhen(auth()->check() && request()->routeIs('dashboard', 'pos.index', 'exchange.*'), 'partials.event-banner')
    @yield('content')
</main>
</div>

@auth
<div class="modal fade" id="scanModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="scanTitle">Scan QR code</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="scanLive"  class="view-width-100"></div>
                <div id="scanTmp" class="d-none"></div>
                <div id="scanErr" class="text-danger small mt-2"></div>
            </div>
        </div>
    </div>
</div>
@endauth

<div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true" aria-labelledby="cfmTitle" aria-describedby="cfmText cfmReview">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-body pt-4 text-center">
                <h5 class="mb-2" id="cfmTitle">Please confirm</h5>
                <div class="text-muted text-break" id="cfmText"></div>
                <dl id="cfmReview" class="row g-2 align-items-baseline text-start small mt-3 mb-0 d-none"></dl>
            </div>
            <div class="modal-footer justify-content-center border-0 pt-0 pb-4">
                <button type="button" class="btn btn-outline-secondary px-4" id="cfmCancel" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger px-4" id="cfmOk">Yes</button>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('vendor/bootstrap/5.3.3/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('js/frontend/responsive.js') }}"></script>

<script src="{{ asset('js/frontend/confirm.js') }}?v={{ filemtime(public_path('js/frontend/confirm.js')) }}"></script>

@auth
@php
$frontend_theme = [
    'storageKey' => 'invenpos_theme_'.auth()->id(),
    'themeUrl' => route('account.theme'),
    'csrf' => csrf_token()
];
@endphp
<script type="application/json">@json($frontend_theme)</script>
<script src="{{ asset('js/frontend/theme.js') }}"></script>
@endauth

@auth
<script src="{{ asset('js/invenscan.js') }}?v={{ $scanVersion }}"></script>
@endauth

@if ($showBell)
    @include('partials.cash-modals')
@endif

@if ($showBell)
@php
$frontend_notifications = [
    'listUrl' => route('notifications.index'),
    'seenUrl' => route('notifications.seen'),
    'csrf' => csrf_token()
];
@endphp
<script type="application/json">@json($frontend_notifications)</script>
<script src="{{ asset('js/frontend/notifications.js') }}"></script>
@endif

@auth
    @include('partials.idle-logout')
@endauth


<script src="{{ asset('js/frontend/ui-actions.js') }}" defer></script>
</body>
</html>
