<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl">Products</h2>
    </x-slot>

    <div class="py-6 max-w-5xl mx-auto px-4 text-gray-900 dark:text-gray-100">
        @if (session('status'))
            <p class="mb-3 text-green-500">{{ session('status') }}</p>
        @endif

        <form method="GET" action="{{ route('products.index') }}" class="mb-4 flex gap-2">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Search name, SKU, barcode">
            <select name="category">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->category_name }}</option>
                @endforeach
            </select>
            <button type="submit">Filter</button>
            <a href="{{ route('products.create') }}">Add product</a>
        </form>

        <table class="w-full text-left">
            <thead>
                <tr><th>Name</th><th>Category</th><th>Price</th><th>Stock</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($products as $product)
                    <tr>
                        <td>{{ $product->p_name }}</td>
                        <td>{{ $product->category?->category_name }}</td>
                        <td>{{ $product->selling_price }}</td>
                        <td>{{ $product->p_quantity }} {{ $product->unit }}</td>
                        <td>
                            <a href="{{ route('products.edit', $product) }}">Edit</a>
                            @role('admin')
                                <form method="POST" action="{{ route('products.destroy', $product) }}" style="display:inline" onsubmit="return confirm('Delete this product?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit">Delete</button>
                                </form>
                            @endrole
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">No products found.</td></tr>
                @endforelse
            </tbody>
        </table>

        <div class="mt-4">{{ $products->links() }}</div>
    </div>
</x-app-layout>