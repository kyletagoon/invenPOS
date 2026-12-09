<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Event;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['tab' => ['nullable', 'in:current,archive']]);
        $archived = $request->query('tab') === 'archive';
        $categories = Category::current()->orderBy('category_name')->get();

        return view('events.index', [
            'archived' => $archived,
            'events' => Event::with(['categories', 'products'])->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))->orderByDesc('id')->paginate(15)->withQueryString(),
            'categories' => $categories,
            'products' => Product::where('is_active', true)->orderBy('p_name')->get(['id', 'p_name', 'sku', 'category_id']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'price_type' => ['required', 'in:fixed_price,percent_off'],
            'value' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'scope' => ['required', 'in:all,categories,selected,category_tree,items'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer', 'distinct', Rule::exists('categories', 'id')->whereNull('archived_at')],
            'products' => ['nullable', 'array'],
            'products.*' => ['integer', 'distinct', Rule::exists('products', 'id')->when($request->input('scope') === 'items', fn ($rule) => $rule->where('is_active', true))],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);

        if ($data['scope'] === 'category_tree') {
            $data['scope'] = 'categories';
        }

        $categories = $data['categories'] ?? [];
        $products = $data['products'] ?? [];

        if ($data['price_type'] === 'percent_off' && (float) $data['value'] > 100) {
            return back()->withInput()->withErrors(['value' => 'A percentage cannot be more than 100.']);
        }
        if (in_array($data['scope'], ['categories', 'category_tree']) && ! $categories) {
            return back()->withInput()->withErrors(['categories' => 'Pick at least one category.']);
        }
        if ($data['scope'] === 'selected' && ! $categories && ! $products) {
            return back()->withInput()->withErrors(['products' => 'Pick at least one category or item.']);
        }

        if ($data['scope'] === 'items' && ! $products) {
            return back()->withInput()->withErrors(['products' => 'Select at least one item. Category filters alone do not include items.']);
        }

        $event = DB::transaction(function () use ($data, $categories, $products) {
            Category::ensureCurrent($categories, 'categories');
            $event = Event::create([
                'name' => $data['name'],
                'price_type' => $data['price_type'],
                'value' => $data['value'],
                'scope' => $data['scope'],
                'starts_on' => $data['starts_on'] ?? null,
                'ends_on' => $data['ends_on'] ?? null,
                'is_active' => true,
            ]);

            if (in_array($data['scope'], ['categories', 'category_tree', 'selected'])) {
                $event->categories()->sync($categories);
            }
            if (in_array($data['scope'], ['selected', 'items'])) {
                $event->products()->sync($products);
            }

            return $event;
        });

        return back()->with('status', 'Event "'.$event->name.'" saved.');
    }

    public function toggle(Event $event): RedirectResponse
    {
        $active = DB::transaction(function () use ($event) {
            $locked = Event::lockForUpdate()->findOrFail($event->id);
            abort_if($locked->archived_at, 404);
            if (! $locked->is_active) {
                Category::ensureCurrent($locked->categories()->pluck('categories.id')->all(), 'event');
            }
            $locked->update(['is_active' => ! $locked->is_active]);

            return $locked->is_active;
        }, 5);

        return back()->with('status', $active ? 'Event turned on.' : 'Event turned off.');
    }

    public function archive(Event $event): RedirectResponse
    {
        DB::transaction(function () use ($event) {
            $locked = Event::lockForUpdate()->findOrFail($event->id);
            if (! $locked->archived_at) {
                $locked->archived_at = now();
                $locked->is_active = false;
                $locked->save();
            }
        }, 5);

        return back()->with('status', 'Event archived.');
    }

    public function restore(Event $event): RedirectResponse
    {
        DB::transaction(function () use ($event) {
            $locked = Event::lockForUpdate()->findOrFail($event->id);
            if ($locked->archived_at) {
                $locked->archived_at = null;
                $locked->is_active = false;
                $locked->save();
            }
        }, 5);

        return back()->with('status', 'Event restored as inactive.');
    }

    public function destroy(Event $event): RedirectResponse
    {
        return $this->archive($event);
    }
}
