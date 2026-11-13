@extends('layouts.bootstrap')
@section('title', 'Employees')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="mb-0 fw-bold">Users</h3>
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
            <input id="pin" readonly class="form-control fs-5 text-center bg-white border-warning" style="max-width:200px" value="{{ session('new_pin')['pin'] }}">
            <button type="button" class="btn btn-dark" onclick="copyPin()">Copy</button>
        </div>
    </div>
    <script>
        function copyPin() {
            const i = document.getElementById('pin');
            i.select();
            if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(i.value); }
            else { document.execCommand('copy'); }
        }
    </script>
@endif

<div class="card shadow-sm border-0 rounded-4">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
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
                @foreach ($users as $user)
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
                                    <span class="rounded-circle {{ $user->is_active ? 'bg-success' : 'bg-secondary' }}" style="width: 8px; height: 8px;"></span>
                                    <span class="small text-muted">{{ $user->is_active ? 'Active' : 'Inactive' }}</span>
                                </span>
                                @if ($user->must_change_password)
                                    <span class="d-flex align-items-center gap-2">
                                        <span class="rounded-circle bg-warning" style="width: 8px; height: 8px;"></span>
                                        <span class="small text-warning-emphasis">Password not set</span>
                                    </span>
                                @endif
                            </div>
                        </td>
                        
                        <td class="text-muted small text-nowrap">
                            {{ $user->last_login_at?->format('M d, Y h:i A') ?? 'Never' }}
                        </td>
                        
                        <td class="text-end pe-4">
                            <div class="d-flex justify-content-end align-items-center gap-3">
                                @if ($user->id !== auth()->id())
                                    
                                    @if ($user->email)
                                        <form method="POST" action="{{ route('admin.users.reset-pin', $user) }}" class="m-0 p-0"
                                              data-confirm="Generate a new PIN for {{ $user->name }} and email it?" data-confirm-ok="Generate PIN" data-confirm-class="btn-dark">
                                            @csrf @method('PATCH')
                                            <button class="btn btn-link text-decoration-none text-muted p-0 small fw-semibold">Reset PIN</button>
                                        </form>
                                    @endif

                                    <form method="POST" action="{{ route('admin.users.toggle', $user) }}" class="m-0 p-0">
                                        @csrf @method('PATCH')
                                        <button class="btn btn-link text-decoration-none text-muted p-0 small fw-semibold">
                                            {{ $user->is_active ? 'Deactivate' : 'Activate' }}
                                        </button>
                                    </form>

                                    <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="m-0 p-0"
                                          data-confirm="Delete {{ $user->name }}? This cannot be undone." data-confirm-ok="Delete">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-link text-decoration-none text-danger p-0 small fw-semibold">Delete</button>
                                    </form>

                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="mt-4">
    {{ $users->links() }}
</div>
@endsection