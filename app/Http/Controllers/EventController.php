<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Event;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(): View
    {
        return view('events.index', [
            'events'     => Event::with(['categories', 'products'])->orderByDesc('id')->get(),
            'categories' => Category::orderBy('category_name')->get(),
            'products'   => Product::where('is_active', true)->orderBy('p_name')->get(['id', 'p_name', 'sku', 'category_id']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name'         => ['required', 'string', 'max:60'],
            'price_type'   => ['required', 'in:fixed_price,percent_off'],
            'value'        => ['required', 'numeric', 'gt:0', 'max:999999'],
            'scope'        => ['required', 'in:all,categories,selected'],
            'categories'   => ['nullable', 'array'],
            'categories.*' => ['exists:categories,id'],
            'products'     => ['nullable', 'array'],
            'products.*'   => ['exists:products,id'],
            'starts_on'    => ['nullable', 'date'],
            'ends_on'      => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);

        $categories = $data['categories'] ?? [];
        $products   = $data['products'] ?? [];

        if ($data['price_type'] === 'percent_off' && (float) $data['value'] > 100) {
            return back()->withInput()->withErrors(['value' => 'A percentage cannot be more than 100.']);
        }
        if ($data['scope'] === 'categories' && ! $categories) {
            return back()->withInput()->withErrors(['categories' => 'Pick at least one category.']);
        }
        if ($data['scope'] === 'selected' && ! $categories && ! $products) {
            return back()->withInput()->withErrors(['products' => 'Pick at least one category or item.']);
        }

        $event = Event::create([
            'name'       => $data['name'],
            'price_type' => $data['price_type'],
            'value'      => $data['value'],
            'scope'      => $data['scope'],
            'starts_on'  => $data['starts_on'] ?? null,
            'ends_on'    => $data['ends_on'] ?? null,
            'is_active'  => true,
        ]);

        if ($data['scope'] !== 'all') {
            $event->categories()->sync($categories);
        }
        if ($data['scope'] === 'selected') {
            $event->products()->sync($products);
        }

        return back()->with('status', 'Event "' . $event->name . '" saved.');
    }

    public function toggle(Event $event): RedirectResponse
    {
        $event->update(['is_active' => ! $event->is_active]);

        return back()->with('status', $event->is_active ? 'Event turned on.' : 'Event turned off.');
    }

    public function destroy(Event $event): RedirectResponse
    {
        $event->delete();

        return back()->with('status', 'Event deleted.');
    }
}