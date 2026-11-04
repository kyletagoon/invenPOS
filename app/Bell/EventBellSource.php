<?php

namespace App\Bell;

use App\Models\Event;
use App\Models\User;
use App\Services\PricingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/** Store events that are running today. Everyone sees them. Remembered for 30 seconds. */
class EventBellSource implements BellSource
{
    public function __construct(private PricingService $pricing) {}

    public function items(User $user): array
    {
        return Cache::remember('bell.running_events', 30, function () {
            $list = [];

            /** @var Event $e */
            foreach ($this->pricing->running() as $e) {
                $list[] = [
                    'type'  => 'event',
                    'title' => 'Event running: ' . $e->name,
                    'body'  => $this->describe($e),
                    'time'  => $e->starts_on
                        ? Carbon::parse($e->starts_on)->startOfDay()
                        : ($e->created_at ?? now()->subDay()),
                    'url'   => route('pos.index'),
                ];
            }

            return $list;
        });
    }

    /** "Price ₱99.00 on all items · until Nov 10" */
    private function describe(Event $e): string
    {
        $what = $e->price_type === 'fixed_price'
            ? 'Price ₱' . number_format((float) $e->value, 2)
            : rtrim(rtrim(number_format((float) $e->value, 2), '0'), '.') . '% off';

        $where = match ($e->scope) {
            'categories' => 'on selected categories',
            'selected'   => 'on selected items',
            default      => 'on all items',
        };

        $until = $e->ends_on ? ' · until ' . Carbon::parse($e->ends_on)->format('M j') : '';

        return $what . ' ' . $where . $until;
    }
}
