@php
    $viewingReceiptCopy = request()->routeIs('pos.receipt') && request()->boolean('copy');
@endphp
<aside class="sc-sidebar offcanvas-xl offcanvas-start" tabindex="-1" id="appSidebar" aria-labelledby="sidebarTitle">
    <div class="sc-sidebar-top">
        <a class="sc-brand" id="sidebarTitle" href="{{ route('dashboard') }}" aria-label="Style Scout PH home"><x-frontend.brand /></a>
        <button class="btn-close btn-close-white d-xl-none" type="button" data-bs-dismiss="offcanvas" data-bs-target="#appSidebar" aria-label="Close navigation"></button>
    </div>

    <nav class="sc-navigation" aria-label="Main navigation">
        @if (! auth()->user()->must_change_password)
            <section aria-labelledby="nav-overview">
                <div class="sc-nav-label" id="nav-overview">Overview</div>
                <x-frontend.nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" icon="menu-dashboard">Dashboard</x-frontend.nav-link>
            </section>

            <section aria-labelledby="nav-sales">
                <div class="sc-nav-label" id="nav-sales">Sales</div>
                <x-frontend.nav-link :href="route('pos.index')" :active="request()->routeIs('pos.*') && ! $viewingReceiptCopy" icon="menu-pos" :primary="true">Point of sale</x-frontend.nav-link>
                <x-frontend.nav-link :href="route('receipts.index')" :active="request()->routeIs('receipts.*') || $viewingReceiptCopy" icon="menu-transactions">Receipts</x-frontend.nav-link>
                <x-frontend.nav-link :href="route('exchange.index')" :active="request()->routeIs('exchange.*')" icon="menu-exchanges">Exchange</x-frontend.nav-link>
                @role('admin')
                    <x-frontend.nav-link :href="route('reports.index')" :active="request()->routeIs('reports.*')" icon="menu-reports">Sales &amp; reports</x-frontend.nav-link>
                @endrole
            </section>

            <section aria-labelledby="nav-inventory">
                <div class="sc-nav-label" id="nav-inventory">Inventory</div>
                <x-frontend.nav-link :href="route('products.index')" :active="request()->routeIs('products.*')" icon="menu-inventory">Inventory</x-frontend.nav-link>
                <x-frontend.nav-link :href="route('low-stock.index')" :active="request()->routeIs('low-stock.*')" icon="menu-low-stock">Low stock @if($lowStockCount > 0)<span class="sc-nav-count">{{ $lowStockCount }}</span>@endif</x-frontend.nav-link>
                <x-frontend.nav-link :href="route('categories.index')" :active="request()->routeIs('categories.*')" icon="menu-categories">Categories</x-frontend.nav-link>
                <x-frontend.nav-link :href="route('stock-requests.index')" :active="request()->routeIs('stock-requests.*')" icon="menu-stock-requests">{{ $isAdminUser ? 'Stock approvals' : 'My stock requests' }} @if($pendingRequests > 0)<span class="sc-nav-count">{{ $pendingRequests }}</span>@endif</x-frontend.nav-link>
                <x-frontend.nav-link :href="route('damaged.index')" :active="request()->routeIs('damaged.*')" icon="menu-damaged">Damaged &amp; pulled items</x-frontend.nav-link>
            </section>

            @role('admin')
                <section aria-labelledby="nav-administration">
                    <div class="sc-nav-label" id="nav-administration">Administration</div>
                    <x-frontend.nav-link :href="route('admin.users.index')" :active="request()->routeIs('admin.users.*')" icon="menu-users">User management</x-frontend.nav-link>
                    <x-frontend.nav-link :href="route('expenses.index')" :active="request()->routeIs('expenses.*')" icon="menu-expenses">Expenses</x-frontend.nav-link>
                    <x-frontend.nav-link :href="route('discounts.index')" :active="request()->routeIs('discounts.*')" icon="menu-discounts">Discount shortcuts</x-frontend.nav-link>
                    <x-frontend.nav-link :href="route('events.index')" :active="request()->routeIs('events.*')" icon="menu-events">Events</x-frontend.nav-link>
                </section>
            @endrole

            <section aria-labelledby="nav-expense-requests">
                <div class="sc-nav-label" id="nav-expense-requests">Cash expenses</div>
                <x-frontend.nav-link :href="route($isAdminUser ? 'admin.expense-approvals.index' : 'expense-requests.index')" :active="request()->routeIs('admin.expense-approvals.*', 'expense-requests.*')" icon="menu-expenses">{{ $isAdminUser ? 'Expense approvals' : 'Expenses' }}</x-frontend.nav-link>
            </section>

            <section aria-labelledby="nav-activity">
                <div class="sc-nav-label" id="nav-activity">Activity</div>
                <x-frontend.nav-link :href="route('activity.index')" :active="request()->routeIs('activity.*')" icon="menu-activity">{{ $isAdminUser ? 'Activity' : 'My activity' }}</x-frontend.nav-link>
            </section>
        @endif
    </nav>
</aside>

