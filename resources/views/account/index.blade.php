@extends('layouts.bootstrap')

@section('title', 'Account settings')

@section('content')
@php
    $user    = auth()->user();
    $colors  = \App\Http\Controllers\AccountController::COLORS;
    $style   = old('avatar_style', $user->avatar_style ?: 'initials');
    $color   = old('avatar_color', $user->avatar_color ?: $colors[0]);
    $photo   = $user->avatar_path ? asset('storage/' . $user->avatar_path) : null;
    $initial = mb_strtoupper(mb_substr($user->name ?: $user->username, 0, 1));
@endphp

<div class="container py-4 view-max-width-980px" >
    <div class="mb-4">
        <div class="text-uppercase small text-body-secondary">Account</div>
        <h1 class="h3 mb-0">Account settings</h1>
    </div>

    @if (session('account_status'))
        <div class="alert alert-success">{{ session('account_status') }}</div>
    @endif

    <div class="row g-4">
        {{-- PROFILE PICTURE --}}
        <div class="col-lg-5">
            <div class="card shadow-sm h-100">
                <div class="card-body p-4">
                    <h2 class="h5 mb-4">Profile picture</h2>

                    <form data-unsaved="profile picture" method="POST" action="{{ route('account.avatar') }}" enctype="multipart/form-data" id="avatarForm">
                        @csrf

                        {{-- Live preview --}}
                        <div class="text-center mb-4">
                            <div id="avPreview"
                                 class="rounded-circle d-inline-flex align-items-center justify-content-center overflow-hidden text-white fw-semibold shadow-sm sc-avatar-preview"
                                 style="--avatar-color:{{ $color }}">
                                <span id="avInitial">{{ $initial }}</span>
                                <img id="avImg" alt="" class="d-none view-width-100-height-100-object-fit-cover" >
                            </div>
                            <div class="mt-2 fw-semibold">{{ $user->name }}</div>
                            <div class="small text-body-secondary">&#64;{{ $user->username }}</div>
                        </div>

                        {{-- Style switch --}}
                        <div class="btn-group w-100 mb-4" role="group" aria-label="Picture style">
                            <input type="radio" class="btn-check" name="avatar_style" id="styleInitials" value="initials" @checked($style === 'initials')>
                            <label class="btn btn-outline-secondary" for="styleInitials">Initials</label>
                            <input type="radio" class="btn-check" name="avatar_style" id="stylePhoto" value="photo" @checked($style === 'photo')>
                            <label class="btn btn-outline-secondary" for="stylePhoto">Photo</label>
                        </div>

                        {{-- Colours (initials only) --}}
                        <div id="colorBox" class="mb-4">
                            <div class="form-label mb-2">Colour</div>
                            <div class="d-flex flex-wrap gap-3">
                                @foreach ($colors as $c)
                                    <label class="m-0" title="{{ $c }}">
                                        <input type="radio" class="btn-check av-color" name="avatar_color" value="{{ $c }}" @checked($color === $c)>
                                        <span class="av-swatch d-block rounded-circle" style="--avatar-color:{{ $c }}"></span>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        {{-- Photo (photo only) --}}
                        <div id="photoBox" class="mb-4">
                            <label for="photoInput" class="form-label">Choose a photo</label>
                            <input type="file" name="photo" id="photoInput" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                            <div class="form-text">JPG, PNG or WEBP, up to 2 MB.</div>
                            @if ($photo)
                                <div class="form-check mt-3">
                                    <input class="form-check-input" type="checkbox" name="remove_photo" value="1" id="removePhoto">
                                    <label class="form-check-label" for="removePhoto">Remove my current photo</label>
                                </div>
                            @endif
                        </div>

                        @if ($errors->avatar->any())
                            <div class="alert alert-danger py-2 small">{{ $errors->avatar->first() }}</div>
                        @endif

                        <button class="btn btn-dark w-100">Save picture</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            {{-- LOGIN DETAILS --}}
            <div class="card shadow-sm mb-4">
                <div class="card-body p-4">
                    <h2 class="h5 mb-3">Login details</h2>
                    <form data-unsaved="account details" method="POST" action="{{ route('account.details') }}">
                        @csrf
                        @method('PATCH')
                        <div class="mb-3">
                            <label for="username" class="form-label">Username</label>
                            <input id="username" name="username" class="form-control @error('username', 'details') is-invalid @enderror"
                                   value="{{ old('username', $user->username) }}" required>
                            @error('username', 'details')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input id="email" type="email" name="email" class="form-control @error('email', 'details') is-invalid @enderror"
                                   value="{{ old('email', $user->email) }}" placeholder="name@example.com">
                            @error('email', 'details')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label for="detailsPass" class="form-label">Current password <span class="text-body-secondary">(only needed when you change your email)</span></label>
                            <input id="detailsPass" type="password" name="current_password" autocomplete="current-password"
                                   class="form-control @error('current_password', 'details') is-invalid @enderror">
                            @error('current_password', 'details')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <button class="btn btn-dark">Save details</button>
                    </form>
                </div>
            </div>

            @role('admin')
                <section class="card shadow-sm mb-4">
                    <div class="card-body p-4">
                        <h2 class="h5 mb-3">Payment types</h2>
                        @foreach (\Illuminate\Support\Facades\DB::table('payment_types')->orderBy('name')->get() as $type)
                            <form method="POST" action="{{ route('payment-types.destroy', $type->name_key) }}" class="d-flex justify-content-between mb-2">
                                @csrf
                                @method('DELETE')
                                <span>{{ $type->name }}</span>
                                <button class="btn btn-sm btn-outline-danger" aria-label="Remove {{ $type->name }}">Remove</button>
                            </form>
                        @endforeach
                        <button type="button" class="btn btn-dark" data-bs-toggle="modal" data-bs-target="#addPaymentType">Add payment</button>
                    </div>
                </section>
                <div class="modal fade" id="addPaymentType" tabindex="-1" aria-labelledby="addPaymentTypeTitle">
                    <div class="modal-dialog modal-dialog-centered">
                        <form class="modal-content" method="POST" action="{{ route('payment-types.store') }}">
                            @csrf
                            <div class="modal-header">
                                <h2 class="modal-title h5" id="addPaymentTypeTitle">Add payment</h2>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                            <label for="paymentTypeName" class="form-label">New electronic payment type</label>
                            <input id="paymentTypeName" name="payment_type" class="form-control mb-2" required maxlength="40"
                                   value="{{ old('payment_type') }}" placeholder="Example: PayPal">
                            @error('payment_type')<div class="text-danger mb-2">{{ $message }}</div>@enderror
                            </div>
                            <div class="modal-footer"><button class="btn btn-dark">Confirm</button></div>
                        </form>
                    </div>
                </div>
                @if (session('payment_type_added'))
                    <div class="modal fade" id="paymentTypeAdded" tabindex="-1" aria-labelledby="paymentTypeAddedTitle">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-body" id="paymentTypeAddedTitle">Mode of payment successfully added</div>
                                <div class="modal-footer"><button type="button" class="btn btn-dark" data-bs-dismiss="modal">OK</button></div>
                            </div>
                        </div>
                    </div>
                @endif
                @if (session('payment_type_added') || $errors->has('payment_type'))
                    <script>
                        window.addEventListener('load', () => {
                            bootstrap.Modal.getOrCreateInstance(document.getElementById(
                                @json(session('payment_type_added') ? 'paymentTypeAdded' : 'addPaymentType')
                            )).show();
                        });
                    </script>
                @endif
            @endrole

            {{-- CHANGE PASSWORD --}}
            <div class="card shadow-sm mb-4">
                <div class="card-body p-4">
                    <h2 class="h5 mb-3">Change password</h2>
                    <form data-unsaved="password change" method="POST" action="{{ route('account.change-password') }}">
                        @csrf
                        @method('PUT')
                        <div class="mb-3">
                            <label for="curPass" class="form-label">Current password</label>
                            <input id="curPass" type="password" name="current_password" autocomplete="current-password"
                                   class="form-control @error('current_password', 'password') is-invalid @enderror" required>
                            @error('current_password', 'password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label for="newPass" class="form-label">New password</label>
                                <input id="newPass" type="password" name="password" autocomplete="new-password"
                                       class="form-control @error('password', 'password') is-invalid @enderror" required>
                                @error('password', 'password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="newPass2" class="form-label">Repeat new password</label>
                                <input id="newPass2" type="password" name="password_confirmation" autocomplete="new-password" class="form-control" required>
                            </div>
                        </div>
                        <x-password-rules password-id="newPass" confirmation-id="newPass2" />
                        <button class="btn btn-dark">Change password</button>
                    </form>
                </div>
            </div>

            {{-- APPEARANCE --}}
            <div class="card shadow-sm">
                <div class="card-body p-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div>
                        <h2 class="h5 mb-1">Appearance</h2>
                        <div class="small text-body-secondary">Dark or light. This is saved on your account.</div>
                    </div>
                    <button type="button" class="btn btn-outline-secondary" data-theme-toggle>Switch to dark mode</button>
                </div>
            </div>
        </div>
    </div>
</div>

<link rel="stylesheet" href="{{ asset('css/frontend/account-index.css') }}">

@php
$frontend_account = [
    'currentPhoto' => $photo
];
@endphp
<script type="application/json">@json($frontend_account)</script>
<script src="{{ asset('js/frontend/account.js') }}"></script>
@endsection
