<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $q = $request->query('q');
        $mainCatId = $request->query('main_cat');
        $subCatId = $request->query('sub_cat');

        $query = Product::query()->with(['category.parent'])->search($q);

        if ($subCatId) {
            $query->where('category_id', $subCatId);
        } elseif ($mainCatId) {
            $subIds = Category::where('parent_id', $mainCatId)->pluck('id')->toArray();
            $query->where(function ($q) use ($mainCatId, $subIds) {
                $q->where('category_id', $mainCatId)->orWhereIn('category_id', $subIds);
            });
        }

        $products = $query->orderBy('p_name')->paginate(20)->withQueryString();
        $mainCategories = Category::whereNull('parent_id')->orderBy('category_name')->get();
        $subCategories = $mainCatId ? Category::where('parent_id', $mainCatId)->orderBy('category_name')->get() : collect();

        return view('products.index', compact('products', 'mainCategories', 'subCategories', 'q', 'mainCatId', 'subCatId'));
    }

    public function create()
    {
        $product = new Product;
        $categories = Category::whereNull('parent_id')->with('children')->orderBy('category_name')->get();

        return view('products.form', compact('product', 'categories'));
    }

    public function store(ProductRequest $request)
    {
        $validated = $request->safe()->except(['sku', 'barcode']);

        $validated['unit'] = 'pc';

        if ($request->hasFile('image')) {
            $validated['image_path'] = $request->file('image')->store('products', 'public');
        }

        DB::transaction(function () use ($validated, $request) {
            $product = Product::create($validated);
            if ($product->p_quantity > 0) {
                StockMovement::create(['product_id' => $product->id, 'user_id' => $request->user()->id,
                    'movement_type' => 'purchase', 'quantity_change' => $product->p_quantity,
                    'reference' => 'Initial stock', 'notes' => 'Opening quantity when product was added']);
            }
        });

        return redirect()->route('products.index')->with('success', 'Product created successfully.');
    }

    public function edit(Product $product)
    {
        $categories = Category::whereNull('parent_id')->with('children')->orderBy('category_name')->get();

        return view('products.form', compact('product', 'categories'));
    }

    public function update(ProductRequest $request, Product $product)
    {
        $validated = $request->safe()->except(['sku', 'barcode', 'p_quantity']);

        if ($request->hasFile('image')) {
            if ($product->image_path) {
                Storage::disk('public')->delete($product->image_path);
            }
            $validated['image_path'] = $request->file('image')->store('products', 'public');
        }

        $product->update($validated);

        return redirect()->route('products.index')->with('success', 'Product updated successfully.');
    }

    public function destroy(Product $product)
    {
        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
        }
        $product->delete();

        return redirect()->route('products.index')->with('success', 'Product deleted successfully.');
    }

    public function lookup(Request $request)
    {
        $q = $request->query('q');
        $product = $request->filled('id')
            ? Product::find($request->integer('id'))
            : Product::where(fn ($query) => $query->where('sku', $q)->orWhere('barcode', $q))->first();
        if (! $product) {
            return response()->json(['error' => 'Product not found'], 404);
        }

        return response()->json($product);
    }

    public function addStock(Request $request, Product $product)
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:255'],
            'reorder_level' => ['sometimes', 'integer', 'min:0'],
        ]);

        DB::transaction(function () use ($product, $validated, $request) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);
            $changes = ['p_quantity' => $locked->p_quantity + $validated['quantity']];
            if ($request->user()->hasRole('admin') && array_key_exists('reorder_level', $validated)) {
                $changes['reorder_level'] = $validated['reorder_level'];
            }
            $locked->update($changes);
            StockMovement::create([
                'product_id' => $locked->id, 'user_id' => $request->user()->id,
                'movement_type' => 'purchase', 'quantity_change' => $validated['quantity'],
                'reference' => 'Quick Restock', 'notes' => $validated['notes'] ?? null,
            ]);
        });

        return redirect()->back()->with('success', 'Stock added successfully.');
    }
}
