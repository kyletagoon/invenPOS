<?php

namespace App\Http\Controllers;

use App\Contracts\StockRequestSubmitter;
use App\Http\Requests\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Services\ProductArchiveService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('role:admin', only: ['edit', 'update', 'destroy', 'archive', 'restore'])];
    }

    public function index(Request $request)
    {
        $filters = $request->validate(['tab' => ['nullable', 'in:current,archive'], 'q' => ['nullable', 'string', 'max:200'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id']]);
        $archived = ($filters['tab'] ?? 'current') === 'archive';
        abort_if($archived && ! $request->user()->hasRole('admin'), 403);
        $q = $filters['q'] ?? null;
        $categoryId = isset($filters['category_id']) ? (int) $filters['category_id'] : null;
        $products = Product::with('category')->when($archived, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->current())->search($q)->inCategory($categoryId)
            ->orderBy('p_name')->paginate(20)->withQueryString();
        $categories = Category::query()->when(! $archived, fn ($q) => $q->current())->orderBy('category_name')->get();

        return view('products.index', compact('products', 'categories', 'q', 'categoryId', 'archived'));
    }

    public function create()
    {
        $product = new Product;
        $categories = Category::current()->orderBy('category_name')->get();

        return view('products.form', compact('product', 'categories'));
    }

    public function store(ProductRequest $request, StockRequestSubmitter $stockRequests)
    {
        $validated = $request->safe()->except(['sku', 'barcode', 'submission_note']);
        $submissionNote = trim((string) $request->validated('submission_note', ''));

        $validated['unit'] = 'pc';
        $needsApproval = ! $request->user()->hasRole('admin');
        $openingRequest = $needsApproval ? (int) $validated['p_quantity'] : 0;
        if ($needsApproval) {
            $validated['p_quantity'] = 0;
            $validated['is_active'] = false;
        }

        if ($request->hasFile('image')) {
            $validated['image_path'] = $request->file('image')->store('products', 'public');
        }

        DB::transaction(function () use ($validated, $request, $stockRequests, $openingRequest, $needsApproval, $submissionNote) {
            Category::ensureCurrent([$validated['category_id'] ?? null]);
            $product = Product::create($validated);
            if ($needsApproval) {
                $stockRequest = $stockRequests->submit($product, $request->user(), $openingRequest, $submissionNote !== '' ? $submissionNote : 'New product: suggested price and opening stock require admin approval');
                $stockRequest->update(['is_new_product' => true]);
            } elseif ($product->p_quantity > 0) {
                StockMovement::create(['product_id' => $product->id, 'user_id' => $request->user()->id,
                    'movement_type' => 'purchase', 'quantity_change' => $product->p_quantity,
                    'reference' => 'Initial stock', 'notes' => 'Opening quantity when product was added']);
            }
        });

        return redirect()->route('products.index')->with('success', $needsApproval
            ? 'Product submitted. Price and starting stock need admin approval before it can be sold.'
            : 'Product created successfully.');
    }

    public function edit(Product $product)
    {
        abort_if($product->archived_at, 404);
        $categories = Category::current()->orderBy('category_name')->get();

        return view('products.form', compact('product', 'categories'));
    }

    public function update(ProductRequest $request, Product $product)
    {
        abort_if($product->archived_at, 404);
        $validated = $request->safe()->except(['sku', 'barcode', 'p_quantity', 'submission_note']);

        DB::transaction(function () use ($product, $validated, $request) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);
            abort_if($locked->archived_at, 404);
            Category::ensureCurrent([array_key_exists('category_id', $validated) ? $validated['category_id'] : $locked->category_id]);
            if ($request->hasFile('image')) {
                if ($locked->image_path) {
                    Storage::disk('public')->delete($locked->image_path);
                }
                $validated['image_path'] = $request->file('image')->store('products', 'public');
            }
            $locked->update($validated);
        });

        return redirect()->route('products.index')->with('success', 'Product updated successfully.');
    }

    public function archive(Request $request, Product $product, ProductArchiveService $archives)
    {
        $archives->archive($product, $request->user());

        return back()->with('success', 'Product archived. Its photo and transaction history are preserved.');
    }

    public function restore(Request $request, Product $product, ProductArchiveService $archives)
    {
        $archives->restore($product, $request->user());

        return back()->with('success', 'Product restored as inactive. Review it in Current inventory before activating it.');
    }

    public function destroy(Request $request, Product $product, ProductArchiveService $archives)
    {
        return $this->archive($request, $product, $archives);
    }

    public function lookup(Request $request)
    {
        $q = $request->query('q');
        $product = $request->filled('id')
            ? Product::current()->find($request->integer('id'))
            : Product::current()->where(fn ($query) => $query->where('sku', $q)->orWhere('barcode', $q))->first();
        if (! $product) {
            return response()->json(['error' => 'Product not found'], 404);
        }

        if (! $request->user()->hasRole('admin')) {
            $product->makeHidden('cost_price');
        }

        return response()->json($product);
    }

    public function addStock(Request $request, Product $product, StockRequestSubmitter $stockRequests)
    {
        abort_if($product->archived_at, 404);
        if (StockRequest::productNeedsApproval($product->id)) {
            return back()->with('error', 'Approve the new product and its starting stock through Stock approvals first.');
        }

        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:255'],
            'reorder_level' => ['sometimes', 'integer', 'min:0'],
        ]);

        if (! $request->user()->hasRole('admin')) {
            $stockRequests->submit($product, $request->user(), $validated['quantity'], $validated['notes'] ?? null);

            return redirect()->back()->with('success', 'Stock request submitted for admin approval.');
        }

        DB::transaction(function () use ($product, $validated, $request) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);
            abort_if($locked->archived_at, 404);
            $changes = ['p_quantity' => $locked->p_quantity + $validated['quantity']];
            if (array_key_exists('reorder_level', $validated)) {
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
