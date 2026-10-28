@extends('layouts.bootstrap')
@section('title', 'Create your password')

@section('content')
<div class="mx-auto" style="max-width:440px">
    <h2>Create your password</h2>
    <p class="text-muted">
        For your security, please replace the PIN you were given with your own password
        before you continue.
    </p>

    <form method="POST" action="{{ route('account.password.update') }}">
        @csrf
        @method('PUT')

        <div class="mb-3">
            <label class="form-label">New password</label>
            <input id="pw" type="password" name="password" autocomplete="new-password"
                   class="form-control @error('password') is-invalid @enderror" required autofocus>
            @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
            <div class="form-text">
                At least 8 characters with one uppercase letter, one lowercase letter,
                one number and one special character (for example ! @ # $ %).
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label">Confirm new password</label>
            <input id="pw2" type="password" name="password_confirmation" autocomplete="new-password"
                   class="form-control" required>
        </div>

        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" id="showPw"
                   onchange="document.getElementById('pw').type = document.getElementById('pw2').type = this.checked ? 'text' : 'password'">
            <label class="form-check-label" for="showPw">Show passwords</label>
        </div>

        <button type="submit" class="btn btn-success">Save password</button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-3">
        @csrf
        <button class="btn btn-link p-0">Log out</button>
    </form>
</div>
@endsection