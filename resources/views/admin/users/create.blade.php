<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl">Create Employee Account</h2>
    </x-slot>

    <div class="py-6 max-w-xl mx-auto">
        @if (session('status'))
            <p>{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('admin.users.store') }}">
            @csrf

            <div>
                <label>Name</label>
                <input type="text" name="name" value="{{ old('name') }}" required>
                @error('name') <p>{{ $message }}</p> @enderror
            </div>

            <div>
                <label>Username</label>
                <input type="text" name="username" value="{{ old('username') }}" required>
                @error('username') <p>{{ $message }}</p> @enderror
            </div>

            <div>
                <label>Temporary Password</label>
                <input type="password" name="password" required>
                @error('password') <p>{{ $message }}</p> @enderror
            </div>

            <button type="submit">Create Account</button>
        </form>
    </div>
</x-app-layout>