<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl">{{ $product->exists ? 'Edit Product' : 'Add Product' }}</h2>
    </x-slot>

    <div class="py-6 max-w-xl mx-auto px-4 text-gray-900 dark:text-gray-100">
        @if ($errors->any())
            <ul class="mb-3 text-red-500">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <form method="POST" action="{{ $product->exists ? route('products.update', $product) : route('products.store') }}">
            @csrf
            @if ($product->exists)
                @method('PUT')
            @endif

            <div><label>Name</label><input type="text" name="p_name" value="{{ old('p_name', $product->p_name) }}" required></div>
            <div><label>SKU</label><input type="text" name="sku" value="{{ old('sku', $product->sku) }}"></div>
            <div><label>Barcode</label><input type="text" name="barcode" value="{{ old('barcode', $product->barcode) }}"></div>

            <div>
                <label>Category</label>
                <select name="category_id">
                    <option value="">None</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(old('category_id', $product->category_id) == $category->id)>{{ $category->category_name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label>Supplier</label>
                <select name="supplier_id">
                    <option value="">None</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected(old('supplier_id', $product->supplier_id) == $supplier->id)>{{ $supplier->supplier_name }}</option>
                    @endforeach
                </select>
            </div>

            <div><label>Unit</label><input type="text" name="unit" value="{{ old('unit', $product->unit) }}" required></div>
            <div><label>Cost price</label><input type="number" step="0.01" name="cost_price" value="{{ old('cost_price', $product->cost_price ?? 0) }}" required></div>
            <div><label>Selling price</label><input type="number" step="0.01" name="selling_price" value="{{ old('selling_price', $product->selling_price ?? 0) }}" required></div>
            <div><label>Quantity</label><input type="number" name="p_quantity" value="{{ old('p_quantity', $product->p_quantity ?? 0) }}" required></div>
            <div><label>Reorder level</label><input type="number" name="reorder_level" value="{{ old('reorder_level', $product->reorder_level) }}" required></div>
            <div><label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product->is_active))> Active</label></div>

            <button type="submit">Save</button>
            <a href="{{ route('products.index') }}">Cancel</a>
        </form>
    </div>
</x-app-layout>