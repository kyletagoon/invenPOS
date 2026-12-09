<?php

namespace App\Http\Controllers;

use App\Models\DiscountPreset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DiscountPresetController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['tab' => ['nullable', 'in:current,archive']]);
        $archived = $request->query('tab') === 'archive';
        return view('discounts.index', [
            'archived' => $archived,
            'presets' => DiscountPreset::query()->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))->orderByDesc('id')->paginate(15)->withQueryString(),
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
        $active = DB::transaction(function () use ($discount) {
            $locked = DiscountPreset::lockForUpdate()->findOrFail($discount->id);
            abort_if($locked->archived_at, 404);
            $locked->update(['is_active' => ! $locked->is_active]);

            return $locked->is_active;
        }, 5);

        return back()->with('status', $active ? 'Shortcut is now shown in POS.' : 'Shortcut is hidden from POS.');
    }

    public function archive(DiscountPreset $discount): RedirectResponse
    {
        DB::transaction(function () use ($discount) {
            $locked = DiscountPreset::lockForUpdate()->findOrFail($discount->id);
            if (! $locked->archived_at) {
                $locked->archived_at = now();
                $locked->is_active = false;
                $locked->save();
            }
        }, 5);

        return back()->with('status', 'Discount shortcut archived.');
    }

    public function restore(DiscountPreset $discount): RedirectResponse
    {
        DB::transaction(function () use ($discount) {
            $locked = DiscountPreset::lockForUpdate()->findOrFail($discount->id);
            if ($locked->archived_at) {
                $locked->archived_at = null;
                $locked->is_active = false;
                $locked->save();
            }
        }, 5);

        return back()->with('status', 'Discount shortcut restored as inactive.');
    }

    public function destroy(DiscountPreset $discount): RedirectResponse
    {
        return $this->archive($discount);
    }
}
