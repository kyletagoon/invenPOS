<?php

namespace App\Http\Controllers;

use App\Http\Requests\CategoryRequest;
use App\Models\Category;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class CategoryController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('role:admin', except: ['index'])];
    }

    public function index(Request $request): View
    {
        $request->validate(['tab' => ['nullable', 'in:current,archive']]);
        $archived = $request->query('tab') === 'archive';
        abort_if($archived && ! $request->user()->hasRole('admin'), 403);
        $categories = Category::withCount(['products' => fn ($query) => $query->current()])
            ->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->current())
            ->orderBy('category_name')->paginate(15)->withQueryString();

        return view('categories.index', compact('categories', 'archived'));
    }

    public function create(): View
    {
        return view('categories.form', ['category' => new Category]);
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        Category::create($request->validated());

        return redirect()->route('categories.index')->with('status', 'Category added.');
    }

    public function edit(Category $category): View
    {
        abort_if($category->archived_at, 404);
        return view('categories.form', compact('category'));
    }

    public function update(CategoryRequest $request, Category $category): RedirectResponse
    {
        abort_if($category->archived_at, 404);
        $category->update($request->validated());

        return redirect()->route('categories.index')->with('status', 'Category updated.');
    }

    public function archive(Category $category): RedirectResponse
    {
        return DB::transaction(function () use ($category) {
            $category = Category::lockForUpdate()->findOrFail($category->id);
            if ($category->products()->current()->exists()) {
                return redirect()->route('categories.index')
                    ->with('error', 'Reassign or archive the current products in this category first.');
            }
            if (Event::whereNull('archived_at')->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))
                ->whereHas('categories', fn ($q) => $q->where('categories.id', $category->id))->exists()) {
                return redirect()->route('categories.index')
                    ->with('error', 'Turn off or archive the active or scheduled events using this category first.');
            }
            if (! $category->archived_at) {
                $category->archived_at = now();
                $category->save();
            }

            return redirect()->route('categories.index')->with('status', 'Category archived.');
        }, 5);
    }

    public function restore(Category $category): RedirectResponse
    {
        $category->archived_at = null;
        $category->save();

        return redirect()->route('categories.index', ['tab' => 'archive'])->with('status', 'Category restored.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        return $this->archive($category);
    }
}
