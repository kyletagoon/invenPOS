<x-app-layout>
    <x-slot name="header">
        <h2>{{ $category->exists ? 'Edit category' : 'Add category' }}</h2>
    </x-slot>

    <div class="py-6 max-w-xl mx-auto px-4">
        <form method="POST"
              action="{{ $category->exists ? route('categories.update', $category) : route('categories.store') }}">
            @csrf
            @if ($category->exists)
                @method('PUT')
            @endif

            <div>
                <label for="category_name">Name</label>
                <input id="category_name" type="text" name="category_name"
                       value="{{ old('category_name', $category->category_name) }}" required>
                @error('category_name')
                    <p style="color: red">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit">Save</button>
            <a href="{{ route('categories.index') }}">Cancel</a>
        </form>
    </div>
</x-app-layout>