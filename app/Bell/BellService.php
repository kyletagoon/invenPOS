<?php

namespace App\Bell;

use App\Models\User;
use Carbon\Carbon;

/** Collects the items of every BellSource and shapes them for the bell menu. */
class BellService
{
    /** @param iterable<BellSource> $sources */
    public function __construct(private iterable $sources) {}

    public function for(User $user): array
    {
        $seen  = $user->notifications_seen_at ? Carbon::parse($user->notifications_seen_at) : null;
        $items = collect();

        foreach ($this->sources as $source) {
            foreach ($source->items($user) as $item) {
                $items->push($item);
            }
        }

        $items = $items->sortByDesc('time')->take(15)->values()->map(fn ($i) => [
            'type'   => $i['type'],
            'title'  => $i['title'],
            'body'   => $i['body'],
            'ago'    => $i['time']->diffForHumans(),
            'unread' => $seen === null || $i['time']->gt($seen),
            'url'    => $i['url'],
        ]);

        return [
            'unread' => $items->where('unread', true)->count(),
            'items'  => $items,
        ];
    }
}
