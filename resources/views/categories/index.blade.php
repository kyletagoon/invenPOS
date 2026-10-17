<x-app-layout>
    <x-slot name="header">
        <h2>Categories</h2>
    </x-slot>

    <div class="py-6 max-w-5xl mx-auto px-4">
        @if (session('status'))
            <p style="color: green">{{ session('status') }}</p>
        @endif
        @if (session('error'))
            <p style="color: red">{{ session('error') }}</p>
        @endif

        <p><a href="{{ route('categories.create') }}">Add category</a></p>

        <table>
            <thead>
                <tr><th>Name</th><th>Products</th><th>Actions</th></tr>
            </thead>
            <tbody>
                @forelse ($categories as $category)
                    <tr>
                        <td>{{ $category->category_name }}</td>
                        <td>{{ $category->products_count }}</td>
                        <td>
                            <a href="{{ route('categories.edit', $category) }}">Edit</a>
                            @role('admin')
                                <form method="POST" action="{{ route('categories.destroy', $category) }}"
                                      style="display:inline" onsubmit="return confirm('Delete this category?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit">Delete</button>
                                </form>
                            @endrole
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3">No categories yet.</td></tr>
                @endforelse
            </tbody>
        </table>

        {{ $categories->links() }}
    </div>
</x-app-layout>