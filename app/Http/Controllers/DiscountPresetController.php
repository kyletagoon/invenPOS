<?php

namespace App\Http\Controllers;

use App\Models\DiscountPreset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DiscountPresetController extends Controller
{
    public function index(): View
    {
        return view('discounts.index', [
            'presets' => DiscountPreset::orderByDesc('id')->paginate(15),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'type' => ['required', 'in:fixed,percent'],
            'value' => ['required', 'numeric', 'gt:0', 'max:999999'],
        ]);

        if ($data['type'] === 'percent' && (float) $data['value'] > 100) {
            return back()->withInput()->withErrors(['value' => 'A percentage cannot be more than 100.']);
        }

        DiscountPreset::create($data + ['is_active' => true]);

        return back()->with('status', 'Discount shortcut added.');
    }

    /** Show or hide a shortcut in the POS window. */
    public function toggle(DiscountPreset $discount): RedirectResponse
    {
        $discount->update(['is_active' => ! $discount->is_active]);

        return back()->with('status', $discount->is_active ? 'Shortcut is now shown in POS.' : 'Shortcut is hidden from POS.');
    }

    public function destroy(DiscountPreset $discount): RedirectResponse
    {
        $discount->delete();

        return back()->with('status', 'Discount shortcut deleted.');
    }
}
