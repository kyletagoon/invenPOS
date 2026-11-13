<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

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
            $query->where(function($q) use ($mainCatId, $subIds) {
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
        $product = new Product();
        $categories = Category::whereNull('parent_id')->with('children')->orderBy('category_name')->get();
        return view('products.form', compact('product', 'categories'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'p_name'        => ['required', 'string', 'max:100'],
            'sku'           => ['nullable', 'string', 'max:50', 'unique:products,sku'],
            'barcode'       => ['nullable', 'string', 'max:50', 'unique:products,barcode'],
            'category_id'   => ['nullable', 'exists:categories,id'],
            'cost_price'    => ['required', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'p_quantity'    => ['required', 'integer', 'min:0'],
            'reorder_level' => ['required', 'integer', 'min:0'],
            'description'   => ['nullable', 'string'],
            'image'         => ['nullable', 'image', 'max:2048'],
            'is_active'     => ['boolean'],
        ]);

        $validated['unit'] = 'pc';

        if ($request->hasFile('image')) {
            $validated['image_path'] = $request->file('image')->store('products', 'public');
        }

        Product::create($validated);
        return redirect()->route('products.index')->with('success', 'Product created successfully.');
    }

    public function edit(Product $product)
    {
        $categories = Category::whereNull('parent_id')->with('children')->orderBy('category_name')->get();
        return view('products.form', compact('product', 'categories'));
    }

    public function update(Request $request, Product $product)
    {
        $validated = $request->validate([
            'p_name'        => ['required', 'string', 'max:100'],
            'sku'           => ['nullable', 'string', 'max:50', Rule::unique('products')->ignore($product->id)],
            'barcode'       => ['nullable', 'string', 'max:50', Rule::unique('products')->ignore($product->id)],
            'category_id'   => ['nullable', 'exists:categories,id'],
            'cost_price'    => ['required', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'reorder_level' => ['required', 'integer', 'min:0'],
            'description'   => ['nullable', 'string'],
            'image'         => ['nullable', 'image', 'max:2048'],
            'is_active'     => ['boolean'],
        ]);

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
        $product = Product::where('sku', $q)->orWhere('barcode', $q)->first();
        if (!$product) {
            return response()->json(['error' => 'Product not found'], 404);
        }
        return response()->json($product);
    }

    public function addStock(Request $request, Product $product)
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
            'notes'    => ['nullable', 'string', 'max:255'],
        ]);

        // FIXED: Replaced increment() with update() so the Observer fires!
        $newQty = $product->p_quantity + $validated['quantity'];
        $product->update(['p_quantity' => $newQty]);

        StockMovement::create([
            'product_id'      => $product->id,
            'user_id'         => $request->user()->id, 
            'movement_type'   => 'purchase',
            'quantity_change' => $validated['quantity'],
            'reference'       => 'Quick Restock',
            'notes'           => $validated['notes'],
        ]);

        return redirect()->back()->with('success', 'Stock added successfully.');
    }
}