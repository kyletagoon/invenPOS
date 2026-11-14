<?php

namespace Tests\Feature;

use App\Models\DiscountPreset;
use App\Models\Event;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\NotificationFeedService;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReadPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_management_history_is_paginated_without_losing_older_records(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        for ($i = 1; $i <= 31; $i++) {
            Event::create(['name' => 'Event '.$i, 'scope' => 'all', 'price_type' => 'fixed_price', 'value' => 50, 'is_active' => true]);
            DiscountPreset::create(['name' => 'Discount '.$i, 'type' => 'fixed', 'value' => 5, 'is_active' => true]);
        }
        $this->actingAs($admin);
        foreach (['events' => 'events', 'discounts' => 'presets'] as $path => $key) {
            $first = $this->get('/'.$path)->assertOk()->viewData($key);
            $last = $this->get('/'.$path.'?page=3')->assertOk()->viewData($key);
            $this->assertSame(31, $first->total());
            $this->assertCount(15, $first->items());
            $this->assertSame(31, $first->items()[0]->id);
            $this->assertCount(1, $last->items());
            $this->assertSame(1, $last->items()[0]->id);
        }
    }

    public function test_dashboard_feed_limits_database_reads_and_keeps_full_activity_available(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 40; $i++) {
            $sale = Sale::create(['receipt_no' => 'PERF-'.$i, 'user_id' => $user->id, 'total' => 100,
                'subtotal' => 100, 'status' => 'completed']);
            $sale->forceFill(['created_at' => now()->startOfDay()->addMinutes($i)])->saveQuietly();
        }
        $from = today();
        $to = today()->endOfDay();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $feed = app(ActivityService::class)->feed($user, $from, $to, 8);
        $queries = collect(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertCount(8, $feed);
        $this->assertSame('Sold: PERF-39', $feed->first()['title']);
        $this->assertTrue($queries->contains(fn ($q) => str_contains($q['query'], 'from "sales"') && str_contains($q['query'], 'limit 8')));
        $full = app(ActivityService::class)->feed($user, $from, $to);
        $this->assertCount(40, $full);
        $this->assertSame($full->take(8)->pluck('title')->all(), $feed->pluck('title')->all());
    }

    public function test_banner_event_lookup_avoids_relations_but_pricing_still_loads_them(): void
    {
        Event::create(['name' => 'Event', 'scope' => 'all', 'price_type' => 'fixed_price', 'value' => 50, 'is_active' => true]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $events = app(PricingService::class)->running(withRelations: false);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(1, $queries);
        $this->assertSame('Event', $events->first()->name);
        $this->assertFalse($events->first()->relationLoaded('products'));
        $priced = app(PricingService::class)->running()->first();
        $this->assertTrue($priced->relationLoaded('products'));
        $this->assertTrue($priced->relationLoaded('categories'));
    }

    public function test_notification_product_queries_stay_bounded_and_keep_names_current(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $products = collect();
        for ($i = 0; $i < 10; $i++) {
            $product = Product::create(['p_name' => 'Requested item '.$i, 'p_quantity' => 30, 'reorder_level' => 5, 'is_active' => true]);
            $products->push($product);
            StockRequest::create(['product_id' => $product->id, 'requested_by' => $admin->id,
                'quantity_change' => 2, 'status' => 'pending']);
        }
        // Resolve permissions before measuring the feed's data queries.
        $admin->hasRole('admin');
        DB::enableQueryLog();
        DB::flushQueryLog();
        $feed = app(NotificationFeedService::class)->for($admin);
        $queries = collect(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(10, $feed['items']);
        $this->assertSame(2, $queries->filter(fn ($q) => str_contains($q['query'], 'from "products"'))->count(),
            'Low stock and requested products should use two queries regardless of request count.');
        foreach ($products as $product) {
            $this->assertTrue($feed['items']->contains('body', 'Requested +2 for '.$product->p_name));
        }
        $products->first()->update(['p_name' => 'Renamed product']);
        $this->assertTrue(app(NotificationFeedService::class)->for($admin)['items']->contains('body', 'Requested +2 for Renamed product'));
    }

    public function test_pos_with_running_event_loads_products_once_and_shows_fresh_prices(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $product = Product::create(['p_name' => 'Event item', 'p_quantity' => 30, 'selling_price' => 100, 'is_active' => true]);
        $event = Event::create(['name' => 'Sale', 'scope' => 'all', 'price_type' => 'fixed_price', 'value' => 50, 'is_active' => true]);
        $this->actingAs($admin);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $this->get('/pos')->assertOk();
        $queries = collect(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame(1, $queries->filter(fn ($q) => str_starts_with($q['query'], 'select * from "products"'))->count(),
            'POS should load its product catalog once, independently of event membership queries.');
        $this->assertSame(50.0, $response->viewData('eventPrices')[$product->id]['price']);
        $event->update(['value' => 40]);
        $this->assertSame(40.0, $this->get('/pos')->assertOk()->viewData('eventPrices')[$product->id]['price']);
        $event->update(['is_active' => false]);
        $this->assertSame([], $this->get('/pos')->assertOk()->viewData('eventPrices'));
    }
}
