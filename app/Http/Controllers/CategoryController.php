<?php

namespace App\Http\Controllers;

use App\Http\Requests\CategoryRequest;
use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class CategoryController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('role:admin', only: ['destroy'])];
    }

    public function index(): View
    {
        $categories = Category::whereNull('parent_id')
            ->with(['children' => function ($query) {
                $query->withCount('products')->orderBy('category_name');
            }])
            ->withCount('products')
            ->orderBy('category_name')
            ->paginate(15);

        $mainCategories = Category::whereNull('parent_id')->orderBy('category_name')->get();

        return view('categories.index', compact('categories', 'mainCategories'));
    }

    public function create(): View
    {
        $mainCategories = Category::whereNull('parent_id')->orderBy('category_name')->get();
        return view('categories.form', [
            'category' => new Category(),
            'mainCategories' => $mainCategories
        ]);
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        Category::create($request->validated());
        return redirect()->route('categories.index')->with('status', 'Category added.');
    }

    public function edit(Category $category): View
    {
        $mainCategories = Category::whereNull('parent_id')->where('id', '!=', $category->id)->orderBy('category_name')->get();
        return view('categories.form', [
            'category' => $category,
            'mainCategories' => $mainCategories
        ]);
    }

    public function update(CategoryRequest $request, Category $category): RedirectResponse
    {
        $category->update($request->validated());
        return redirect()->route('categories.index')->with('status', 'Category updated.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        // 1. Check if it's a main category with subcategories
        if ($category->children()->exists()) {
            return redirect()->route('categories.index')
                ->with('error', 'Cannot delete this main category because it has subcategories. Delete the subcategories first.');
        }

        // 2. Check if it has products
        if ($category->products()->exists()) {
            return redirect()->route('categories.index')
                ->with('error', 'Cannot delete this category because it still has products assigned to it.');
        }

        $category->delete();
        return redirect()->route('categories.index')->with('status', 'Category deleted.');
    }
}