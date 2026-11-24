<aside class="sc-sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="appSidebar" aria-labelledby="sidebarTitle">
    <div class="sc-sidebar-top">
        <a class="sc-brand" id="sidebarTitle" href="{{ route('dashboard') }}" aria-label="Style Scout PH home"><x-frontend.brand /></a>
        <button class="btn-close btn-close-white d-lg-none" type="button" data-bs-dismiss="offcanvas" data-bs-target="#appSidebar" aria-label="Close navigation"></button>
    </div>
    <nav class="sc-navigation" aria-label="Main navigation">
        @if (! auth()->user()->must_change_password)
            <x-frontend.nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" icon="menu-dashboard">Dashboard</x-frontend.nav-link>
            <x-frontend.nav-link :href="route('products.index')" :active="request()->routeIs('products.*')" icon="menu-inventory">Inventory</x-frontend.nav-link>
            <x-frontend.nav-link :href="route('pos.index')" :active="request()->routeIs('pos.*')" icon="menu-pos">Point of sale</x-frontend.nav-link>
            @role('admin')
                <x-frontend.nav-link :href="route('reports.index')" :active="request()->routeIs('reports.*')" icon="menu-reports">Sales &amp; reports</x-frontend.nav-link>
            @endrole
            <x-frontend.nav-link :href="route('receipts.index')" :active="request()->routeIs('receipts.*')" icon="menu-transactions">{{ $isAdminUser ? 'Transactions' : 'My sales' }}</x-frontend.nav-link>
            <x-frontend.nav-link :href="route('exchange.index')" :active="request()->routeIs('exchange.*')" icon="menu-exchanges">Exchanges</x-frontend.nav-link>
            <div class="sc-nav-label">Inventory tools</div>
            <x-frontend.nav-link :href="route('low-stock.index')" :active="request()->routeIs('low-stock.*')" icon="menu-low-stock">Low stock @if($lowStockCount > 0)<span class="sc-nav-count">{{ $lowStockCount }}</span>@endif</x-frontend.nav-link>
            <x-frontend.nav-link :href="route('categories.index')" :active="request()->routeIs('categories.*')" icon="menu-categories">Categories</x-frontend.nav-link>
            <x-frontend.nav-link :href="route('stock-requests.index')" :active="request()->routeIs('stock-requests.*')" icon="menu-stock-requests">{{ $isAdminUser ? 'Stock approvals' : 'My stock requests' }} @if($pendingRequests > 0)<span class="sc-nav-count">{{ $pendingRequests }}</span>@endif</x-frontend.nav-link>
            <x-frontend.nav-link :href="route('damaged.index')" :active="request()->routeIs('damaged.*')" icon="menu-damaged">Damaged products</x-frontend.nav-link>
            @role('admin')
                <div class="sc-nav-label">Management</div>
                <x-frontend.nav-link :href="route('admin.users.index')" :active="request()->routeIs('admin.users.*')" icon="menu-users">User management</x-frontend.nav-link>
                <x-frontend.nav-link :href="route('expenses.index')" :active="request()->routeIs('expenses.*')" icon="menu-expenses">Expenses</x-frontend.nav-link>
                <x-frontend.nav-link :href="route('discounts.index')" :active="request()->routeIs('discounts.*')" icon="menu-discounts">Discounts</x-frontend.nav-link>
                <x-frontend.nav-link :href="route('events.index')" :active="request()->routeIs('events.*')" icon="menu-events">Store events</x-frontend.nav-link>
            @endrole
            <x-frontend.nav-link :href="route('activity.index')" :active="request()->routeIs('activity.*')" icon="menu-activity">{{ $isAdminUser ? 'Activity' : 'My activity' }}</x-frontend.nav-link>
            <x-frontend.nav-link :href="route('account.index')" :active="request()->routeIs('account.*')" icon="menu-account">Account settings</x-frontend.nav-link>
        @endif
    </nav>
    <div class="sc-sidebar-footer">
        <span class="sc-nav-label">{{ $isAdminUser ? 'Administrator' : 'Staff access' }}</span>
        <form method="POST" action="{{ route('logout') }}">@csrf
            <button type="submit" class="sc-nav-link"><img src="{{ asset('images/ui/menu-logout.svg') }}" alt="">Log out</button>
        </form>
    </div>
</aside>
