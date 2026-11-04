<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Contracts\StockAdjuster;
use App\Contracts\StockRequestSubmitter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;

class ProductController extends Controller implements HasMiddleware
{
    public function __construct(
        private StockAdjuster $adjuster,
        private StockRequestSubmitter $submitter,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('role:admin', only: ['destroy'])];
    }

    public function index(Request $request): View
    {
        $products = Product::with('category')
            ->search($request->query('q'))
            ->inCategory($request->integer('category') ?: null)
            ->orderBy('p_name')
            ->paginate(15)
            ->withQueryString();

        return view('products.index', [
            'products' => $products,
            'categories' => Category::orderBy('category_name')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('products.form', [
            'product' => new Product([
                'unit' => 'pc',
                'reorder_level' => 5,
                'is_active' => true,
                'sku' => $request->query('sku'), // filled in when coming from a scan
            ]),
            'categories' => Category::orderBy('category_name')->get(),
            'suppliers' => Supplier::orderBy('supplier_name')->get(),
        ]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $data = $this->dataWithImage($request);

        // The starting quantity goes through the stock rules (approval for employees).
        $qty = (int) ($data['p_quantity'] ?? 0);
        $data['p_quantity'] = 0;

        $product = Product::create($data);

        $message = 'Product added.';
        if ($qty > 0) {
            try {
                $message .= $this->changeStock($product, $qty, 'Initial stock');
            } catch (RuntimeException $e) {
                return redirect()->route('products.index')->with('error', $e->getMessage());
            }
        }

        return redirect()->route('products.index')->with('status', $message);
    }

    public function edit(Product $product): View
    {
        return view('products.form', [
            'product' => $product,
            'categories' => Category::orderBy('category_name')->get(),
            'suppliers' => Supplier::orderBy('supplier_name')->get(),
        ]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $data = $this->dataWithImage($request, $product);

        // A changed quantity goes through the stock rules, not straight into the product.
        $delta = 0;
        if (array_key_exists('p_quantity', $data)) {
            $delta = (int) $data['p_quantity'] - (int) $product->p_quantity;
            unset($data['p_quantity']);
        }

        $product->update($data);

        $message = 'Product updated.';
        if ($delta !== 0) {
            try {
                $message .= $this->changeStock($product, $delta, 'Quantity edited on the product page');
            } catch (RuntimeException $e) {
                return redirect()->route('products.index')->with('error', $e->getMessage());
            }
        }

        return redirect()->route('products.index')->with('status', $message);
    }

    public function destroy(Product $product): RedirectResponse
    {
        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
        }
        $product->delete();

        return redirect()->route('products.index')->with('status', 'Product deleted.');
    }

    /** Used by the scanner: find a product by the scanned code (SKU or barcode). */
    public function lookup(Request $request): JsonResponse
    {
        $code = trim((string) $request->query('code', ''));

        $product = $code === ''
            ? null
            : Product::where('sku', $code)->orWhere('barcode', $code)->first();

        if (! $product) {
            return response()->json(['found' => false, 'code' => $code]);
        }

        return response()->json([
            'found' => true,
            'product' => [
                'id'       => $product->id,
                'name'     => $product->p_name,
                'sku'      => $product->sku,
                'quantity' => (int) $product->p_quantity,
                'image'    => $product->image_url,
                'add_url'  => route('products.add-stock', $product),
                'edit_url' => route('products.edit', $product),
            ],
        ]);
    }

    /** Quick "add N pieces" after a scan. Admins add at once, employees send a request. */
    public function addStock(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        try {
            $message = 'Stock for ' . $product->p_name . ' updated.'
                . $this->changeStock($product, (int) $data['quantity'], 'Added by QR scan');
        } catch (RuntimeException $e) {
            return redirect()->route('products.index')->with('error', $e->getMessage());
        }

        return redirect()->route('products.index')->with('status', $message);
    }

    /** Admins change stock at once. Employees send a request for an admin to approve. */
    private function changeStock(Product $product, int $delta, string $reason): string
    {
        /** @var User $user */
        $user = Auth::user();

        if ($user->hasRole('admin')) {
            $this->adjuster->applyDirect($product, $user, $delta, $reason);
            return '';
        }

        $this->submitter->submit($product, $user, $delta, $reason);

        return ' The stock change of ' . sprintf('%+d', $delta) . ' was sent to an admin for approval.';
    }

    /** Validated data, with an uploaded photo saved to storage and the old photo removed. */
    private function dataWithImage(ProductRequest $request, ?Product $product = null): array
    {
        $data = $request->validated();
        unset($data['image']);

        if ($request->hasFile('image')) {
            if ($product?->image_path) {
                Storage::disk('public')->delete($product->image_path);
            }
            $data['image_path'] = $request->file('image')->store('products', 'public');
        }

        return $data;
    }
}