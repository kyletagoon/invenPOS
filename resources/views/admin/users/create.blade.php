@extends('layouts.bootstrap')
@section('title', 'Add user')

@section('content')
<div class="mx-auto view-max-width-480px" >
    <h2>Add user</h2>

    <form data-unsaved="new employee" method="POST" action="{{ route('admin.users.store') }}">
        @csrf

        <div class="mb-3">
            <label for="field-admin-users-create-name-1" class="form-label">Full name</label>
            <input id="field-admin-users-create-name-1" type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name') }}" required>
            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3">
            <label for="field-admin-users-create-username-2" class="form-label">Username</label>
            <input id="field-admin-users-create-username-2" type="text" name="username" class="form-control @error('username') is-invalid @enderror" value="{{ old('username') }}" required>
            @error('username') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3">
            <label for="field-admin-users-create-email-3" class="form-label">Email</label>
            <input id="field-admin-users-create-email-3" type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email') }}" required>
            @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            <div class="form-text">The 6-digit PIN will be sent to this email.</div>
        </div>

        <div class="mb-3">
            <label for="field-admin-users-create-role-4" class="form-label">Role</label>
            <select id="field-admin-users-create-role-4" name="role" class="form-select @error('role') is-invalid @enderror" required>
                <option value="employee" {{ old('role', 'employee') === 'employee' ? 'selected' : '' }}>Employee (Cashier / Staff)</option>
                <option value="admin" {{ old('role') === 'admin' ? 'selected' : '' }}>Admin (Co-Admin, Full Access)</option>
            </select>
            @error('role') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <p class="text-muted small">
            A 6-digit PIN is generated automatically and emailed. On first sign-in the user must
            create their own password.
        </p>

        <button type="submit" class="btn btn-success">Create user</button>
        <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary">Cancel</a>
    </form>
</div>
@endsection