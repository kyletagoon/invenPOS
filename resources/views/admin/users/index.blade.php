@extends('layouts.bootstrap')
@section('title', 'User management')

@section('content')
<div class="sc-page-heading d-flex justify-content-between align-items-center mb-4">
    <div><div class="sc-eyebrow">Team</div><h2 class="mb-1">User management</h2><p class="text-muted mb-0">Manage employee accounts and access.</p></div>
    <a href="{{ route('admin.users.create') }}" class="btn btn-dark px-4 rounded-pill">Add User</a>
</div>

@if (session('status'))
    <div class="alert alert-success border-0 shadow-sm">{{ session('status') }}</div>
@endif

@if (session('error'))
    <div class="alert alert-danger border-0 shadow-sm">{{ session('error') }}</div>
@endif

@if (session('new_pin'))
    <div class="alert alert-warning border-0 shadow-sm">
        <strong>{{ session('new_pin')['name'] }}</strong>: share this PIN now. It will not be shown again.
        <div class="d-flex gap-2 mt-2">
            <input id="pin" readonly class="form-control fs-5 text-center bg-white border-warning view-max-width-200px"  value="{{ session('new_pin')['pin'] }}">
            <button type="button" class="btn btn-dark" data-action="copy-pin">Copy</button>
        </div>
    </div>
    <script src="{{ asset('js/frontend/users.js') }}"></script>
@endif

@if ($errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
@endif
<nav class="d-flex flex-wrap gap-2 mb-3" aria-label="User lists">
    <a class="btn {{ ! $archived ? 'btn-dark' : 'btn-outline-secondary' }}" @if(! $archived) aria-current="page" @endif href="{{ route('admin.users.index') }}">Current</a>
    <a class="btn {{ $archived ? 'btn-dark' : 'btn-outline-secondary' }}" @if($archived) aria-current="page" @endif href="{{ route('admin.users.index', ['tab' => 'archive']) }}">Archive</a>
</nav>
<p class="text-muted small">{{ $archived ? 'Former employees. Restoring an account keeps it inactive until you activate it.' : 'Active users appear first, followed by inactive users.' }}</p>
<div class="card shadow-sm border-0 rounded-4">
    <p class="sc-table-hint px-3 pt-3">Swipe or scroll the table to see all columns and actions.</p>
    <div class="table-responsive" tabindex="0" role="region" aria-label="Users table">
        <table class="table table-hover align-middle mb-0 sc-users-table">
            <thead class="table-light">
                <tr>
                    <th class="text-muted small text-uppercase fw-semibold border-0 py-3 ps-4">User</th>
                    <th class="text-muted small text-uppercase fw-semibold border-0 py-3">Role</th>
                    <th class="text-muted small text-uppercase fw-semibold border-0 py-3">Status</th>
                    <th class="text-muted small text-uppercase fw-semibold border-0 py-3 text-nowrap">Last Login</th>
                    <th class="text-muted small text-uppercase fw-semibold border-0 py-3 text-end pe-4">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td class="ps-4 py-3">
                            <div class="d-flex align-items-center gap-3">
                                @include('partials.avatar', ['user' => $user, 'size' => 44])
                                
                                <div>
                                    <div class="fw-semibold text-dark">{{ $user->name }}</div>
                                    <div class="text-muted small">
                                        {{ '@' . $user->username }}
                                        @if(!empty($user->email))
                                            <span class="mx-1">&middot;</span> {{ $user->email }}
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </td>
                        
                        <td>
                            <span class="fw-semibold {{ $user->hasRole('admin') ? 'text-dark' : 'text-primary' }}">
                                {{ $user->hasRole('admin') ? 'Admin' : 'Employee' }}
                            </span>
                        </td>
                        
                        <td>
                            <div class="d-flex flex-column gap-1">
                                <span class="d-flex align-items-center gap-2">
                                    <span class="rounded-circle {{ $user->is_active ? 'bg-success' : 'bg-secondary' }} view-width-8px-height-8px" ></span>
                                    <span class="small text-muted">{{ $archived ? 'Archived' : ($user->is_active ? 'Active' : 'Inactive') }}</span>
                                </span>
                                @if ($user->must_change_password)
                                    <span class="d-flex align-items-center gap-2">
                                        <span class="rounded-circle bg-warning view-width-8px-height-8px" ></span>
                                        <span class="small text-warning-emphasis">Password not set</span>
                                    </span>
                                @endif
                            </div>
                        </td>
                        
                        <td class="text-muted small text-nowrap">
                            {{ $user->last_login_at?->format('M d, Y h:i A') ?? 'Never' }}
                        </td>
                        
                        <td class="text-end pe-4">
                            <div class="sc-row-actions d-flex justify-content-end align-items-center gap-2 flex-wrap">
                                @if ($user->id !== auth()->id())
                                    
                                    @if ($archived)
                                        <form method="POST" action="{{ route('admin.users.restore', $user) }}" data-confirm="Restore {{ $user->name }} as inactive? They cannot log in until you activate the account." data-confirm-ok="Restore">
                                            @csrf @method('PATCH')
                                            <button class="btn btn-sm btn-outline-dark">Restore</button>
                                        </form>
                                    @else
                                        @if ($user->email)
                                            <form method="POST" action="{{ route('admin.users.reset-pin', $user) }}" data-confirm="Generate a new PIN for {{ $user->name }}?" data-confirm-ok="Generate PIN">
                                                @csrf @method('PATCH')
                                                <button class="btn btn-sm btn-outline-secondary">Reset PIN</button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('admin.users.toggle', $user) }}" data-confirm="{{ $user->is_active ? 'Deactivate' : 'Activate' }} this account?" data-confirm-ok="{{ $user->is_active ? 'Deactivate account' : 'Activate account' }}">
                                            @csrf @method('PATCH')
                                            <button class="btn btn-sm btn-outline-secondary">{{ $user->is_active ? 'Deactivate' : 'Activate' }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.users.archive', $user) }}" data-confirm="Archive {{ $user->name }} and block login? Their history will be preserved." data-confirm-ok="Archive">
                                            @csrf @method('PATCH')
                                            <button class="btn btn-sm btn-outline-danger">Archive</button>
                                        </form>
                                    @endif

                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">No users in this list.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-4">
    {{ $users->links() }}
</div>
@endsection