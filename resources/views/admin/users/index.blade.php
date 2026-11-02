@extends('layouts.bootstrap')
@section('title', 'Employees')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Users</h2>
    <a href="{{ route('admin.users.create') }}" class="btn btn-success">Add user</a>
</div>

@if (session('status'))
    <div class="alert alert-success">{{ session('status') }}</div>
@endif

@if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

@if (session('new_pin'))
    <div class="alert alert-warning">
        <strong>{{ session('new_pin')['name'] }}</strong>: share this PIN now. It will not be shown again.
        <div class="d-flex gap-2 mt-2">
            <input id="pin" readonly class="form-control fs-4 text-center" style="max-width:200px" value="{{ session('new_pin')['pin'] }}">
            <button type="button" class="btn btn-dark" onclick="copyPin()">Copy PIN</button>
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

<table class="table table-striped align-middle">
    <thead>
        <tr><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th>Last login</th><th></th></tr>
    </thead>
    <tbody>
        @foreach ($users as $user)
            <tr>
                <td>{{ $user->name }}</td>
                <td>{{ $user->username }}</td>
                <td>{{ $user->email ?: '-' }}</td>
                <td>
                    <span class="badge {{ $user->hasRole('admin') ? 'bg-dark' : 'bg-info text-dark' }}">
                        {{ $user->hasRole('admin') ? 'Admin' : 'Employee' }}
                    </span>
                </td>
                <td>
                    <span class="badge {{ $user->is_active ? 'bg-success' : 'bg-secondary' }}">
                        {{ $user->is_active ? 'Active' : 'Inactive' }}
                    </span>
                    @if ($user->must_change_password)
                        <span class="badge bg-warning text-dark">Password not set</span>
                    @endif
                </td>
                <td>{{ $user->last_login_at?->format('M d, h:i A') ?? 'Never' }}</td>
                <td class="text-end">
                    @if ($user->id !== auth()->id())
                        @if ($user->email)
                            <form method="POST" action="{{ route('admin.users.reset-pin', $user) }}" class="d-inline"
                                  data-confirm="Generate a new PIN for {{ $user->name }} and email it?" data-confirm-ok="Generate PIN" data-confirm-class="btn-dark">
                                @csrf @method('PATCH')
                                <button class="btn btn-sm btn-outline-primary">Reset PIN</button>
                            </form>
                        @endif

                        <form method="POST" action="{{ route('admin.users.toggle', $user) }}" class="d-inline">
                            @csrf @method('PATCH')
                            <button class="btn btn-sm btn-outline-secondary">
                                {{ $user->is_active ? 'Deactivate' : 'Activate' }}
                            </button>
                        </form>

                        <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="d-inline"
                              data-confirm="Delete {{ $user->name }}? This cannot be undone." data-confirm-ok="Delete">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    @endif
                </td>
            </tr>
        @endforeach
    </tbody>
</table>

{{ $users->links() }}
@endsection