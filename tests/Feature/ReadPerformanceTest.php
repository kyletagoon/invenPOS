<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\NotificationFeedService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReadPerformanceTest extends TestCase
{
    use RefreshDatabase;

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
