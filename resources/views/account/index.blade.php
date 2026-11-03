@extends('layouts.bootstrap')
@section('title', 'Account settings')

@section('content')
@php
    $u = auth()->user();
    $colors = \App\Http\Controllers\AccountController::COLORS;
@endphp

<div class="mb-3">
    <div class="text-uppercase small text-muted">Account</div>
    <h2 class="mb-0">Account settings</h2>
</div>

@if (session('account_status'))
    <div class="alert alert-success alert-dismissible fade show">
        {{ session('account_status') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

<div class="row g-3">

    {{-- PROFILE PICTURE --}}
    <div class="col-lg-5">
        <div class="card h-100"><div class="card-body">
            <h5>Profile picture</h5>
            <div class="d-flex align-items-center gap-3 mb-3">
                @include('partials.avatar', ['user' => $u, 'size' => 72])
                <div>
                    <div class="fw-semibold">{{ $u->name }}</div>
                    <div class="small text-muted">{{ '@' . $u->username }}</div>
                </div>
            </div>

            <form method="POST" action="{{ route('account.avatar') }}" enctype="multipart/form-data">
                @csrf
                <div class="mb-3">
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="avatar_style" id="stI" value="initials"
                               {{ old('avatar_style', $u->avatar_style ?: 'initials') === 'initials' ? 'checked' : '' }}>
                        <label class="form-check-label" for="stI">Use my initials</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="avatar_style" id="stP" value="photo"
                               {{ old('avatar_style', $u->avatar_style) === 'photo' ? 'checked' : '' }}>
                        <label class="form-check-label" for="stP">Use a photo</label>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Colour for initials</label>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach ($colors as $c)
                            <label class="m-0" style="cursor:pointer">
                                <input type="radio" name="avatar_color" value="{{ $c }}" class="visually-hidden"
                                       {{ old('avatar_color', $u->avatar_color ?: '#212529') === $c ? 'checked' : '' }}>
                                <span class="swatch d-inline-block rounded-circle" style="width:30px;height:30px;background:{{ $c }}"></span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Photo (JPG, PNG or WEBP, up to 2 MB)</label>
                    <input type="file" name="photo" accept="image/*" class="form-control">
                    @if ($u->avatar_path)
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" name="remove_photo" value="1" id="rmP">
                            <label class="form-check-label small" for="rmP">Remove my current photo</label>
                        </div>
                    @endif
                </div>

                @if ($errors->avatar->any())
                    <div class="alert alert-danger py-2 small">{{ $errors->avatar->first() }}</div>
                @endif
                <button class="btn btn-dark">Save picture</button>
            </form>
        </div></div>
    </div>

    <div class="col-lg-7 d-flex flex-column gap-3">

        {{-- DETAILS --}}
        <div class="card"><div class="card-body">
            <h5>Login details</h5>
            <form method="POST" action="{{ route('account.details') }}">
                @csrf
                @method('PATCH')
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Username</label>
                    <input name="username" class="form-control" value="{{ old('username', $u->username) }}" required>
                    @if ($errors->details->has('username'))<div class="text-danger small mt-1">{{ $errors->details->first('username') }}</div>@endif
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Email</label>
                    <input type="email" name="email" class="form-control" value="{{ old('email', $u->email) }}" placeholder="name@example.com">
                    @if ($errors->details->has('email'))<div class="text-danger small mt-1">{{ $errors->details->first('email') }}</div>@endif
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Current password <span class="text-muted fw-normal">(only needed when you change your email)</span></label>
                    <input type="password" name="current_password" class="form-control" autocomplete="current-password">
                    @if ($errors->details->has('current_password'))<div class="text-danger small mt-1">{{ $errors->details->first('current_password') }}</div>@endif
                </div>
                <button class="btn btn-dark">Save details</button>
            </form>
        </div></div>

        {{-- PASSWORD --}}
        <div class="card"><div class="card-body">
            <h5>Change password</h5>
            <form method="POST" action="{{ route('account.change-password') }}">
                @csrf
                @method('PUT')
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Current password</label>
                    <input type="password" name="current_password" class="form-control" autocomplete="current-password" required>
                    @if ($errors->password->has('current_password'))<div class="text-danger small mt-1">{{ $errors->password->first('current_password') }}</div>@endif
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">New password</label>
                        <input type="password" name="password" class="form-control" autocomplete="new-password" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Repeat new password</label>
                        <input type="password" name="password_confirmation" class="form-control" autocomplete="new-password" required>
                    </div>
                    @if ($errors->password->has('password'))<div class="col-12 text-danger small">{{ $errors->password->first('password') }}</div>@endif
                </div>
                <button class="btn btn-dark">Change password</button>
            </form>
        </div></div>

        {{-- APPEARANCE --}}
        <div class="card"><div class="card-body d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0">Appearance</h5>
                <div class="small text-muted">Dark or light. This is saved on your account.</div>
            </div>
            <button type="button" class="btn btn-outline-secondary" data-theme-toggle>Switch mode</button>
        </div></div>
    </div>
</div>

<style>
    .swatch { border: 3px solid transparent; box-shadow: 0 0 0 1px rgba(0,0,0,.25); }
    input:checked + .swatch { border-color: var(--bs-body-bg); box-shadow: 0 0 0 3px var(--bs-primary); }
</style>
@endsection