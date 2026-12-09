<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DiscountPreset;
use App\Models\Event;
use App\Models\Exchange;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ConfigurationArchiveTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::findOrCreate('admin'));
        $this->employee = User::factory()->create();
        $this->employee->assignRole(Role::findOrCreate('employee'));
        $this->actingAs($this->admin);
    }

    private function product(?Category $category = null, int $price = 100, int $stock = 10): Product
    {
        return Product::create(['p_name' => 'Archive QA '.Str::random(6), 'category_id' => $category?->id,
            'cost_price' => 20, 'selling_price' => $price, 'p_quantity' => $stock, 'is_active' => true]);
    }

    private function salePayload(Product $product, array $payment): array
    {
        return ['client_uuid' => (string) Str::uuid(), 'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [$payment]];
    }

    public function test_payment_archive_preserves_sales_blocks_checkout_and_exchange_and_restores(): void
    {
        $this->post('/account/payment-types', ['payment_type' => 'Maya'])->assertSessionHasNoErrors();
        $this->post('/account/payment-types', ['payment_type' => 'Store Wallet'])->assertSessionHasNoErrors();
        $old = $this->product();
        $new = $this->product(null, 150);
        $payment = ['method' => 'maya', 'amount' => 100, 'reference_no' => '001234567890', 'manually_verified' => true];
        $this->postJson('/pos/checkout', $this->salePayload($old, $payment))->assertOk();
        $sale = Sale::firstOrFail();

        $this->patch('/account/payment-types/MAYA/archive')->assertRedirect('/dashboard');
        $this->patch('/account/payment-types/STOREWALLET/archive')->assertRedirect('/dashboard');
        $this->assertNotNull(DB::table('payment_types')->where('name_key', 'MAYA')->value('archived_at'));
        $this->assertDatabaseHas('payments', ['sale_id' => $sale->id, 'm_payment' => 'maya', 'reference_no' => '001234567890']);
        $day = today();
        $sheet = app(\App\Services\DailySheetExport::class)->build($day, $day->copy()->endOfDay(), 0)->getSheet(0);
        $labels = array_column($sheet->rangeToArray('A1:A'.$sheet->getHighestRow()), 0);
        $row = array_search('Maya', $labels, true);
        $this->assertNotFalse($row);
        $this->assertEquals(100, $sheet->getCell('B'.($row + 1))->getCalculatedValue());
        $this->get('/dashboard')->assertOk()->assertSee('Restore Maya')->assertSee('Restore Store Wallet');
        $this->post('/account/payment-types', ['payment_type' => 'm-aya'])->assertSessionHasErrors('payment_type');
        $this->actingAs($this->employee)->get('/pos')->assertOk()->assertDontSee('"name_key":"MAYA"', false)
            ->assertDontSee('"name_key":"STOREWALLET"', false);
        $this->get('/exchange?receipt='.$sale->receipt_no)->assertOk()
            ->assertDontSee('<option value="maya"', false)->assertDontSee('<option value="Store Wallet">', false);

        $payment['reference_no'] = '009876543210';
        foreach ([$payment, array_replace($payment, ['method' => 'other', 'other_type' => 'M-aya']),
            array_replace($payment, ['method' => 'other', 'other_type' => 'store-wallet'])] as $attempt) {
            $this->postJson('/pos/checkout', $this->salePayload($old, $attempt))
                ->assertUnprocessable()->assertJsonValidationErrors('payments');
        }
        $this->assertSame(1, Sale::count());
        $this->assertSame(9, $old->fresh()->p_quantity);
        $exchange = ['client_uuid' => (string) Str::uuid(), 'original_sale_id' => $sale->id,
            'returns' => [$sale->items()->firstOrFail()->id => ['quantity' => 1, 'condition' => 'good']],
            'items' => [['product_id' => $new->id, 'quantity' => 1]],
            'payment' => array_replace($payment, ['amount' => 50])];
        $this->post('/exchange', $exchange)->assertSessionHasErrors('payments');
        $this->assertSame(0, Exchange::count());
        $this->assertSame(10, $new->fresh()->p_quantity);

        $this->actingAs($this->admin)->patch('/account/payment-types/MAYA/restore')->assertRedirect('/dashboard');
        $this->assertNull(DB::table('payment_types')->where('name_key', 'MAYA')->value('archived_at'));
        $this->actingAs($this->employee)->get('/exchange?receipt='.$sale->receipt_no)->assertOk()->assertSee('<option value="maya"', false);
        $this->post('/exchange', $exchange)->assertSessionHasNoErrors();
        $this->assertSame(1, Exchange::count());
        $this->assertSame('009876543210', Exchange::firstOrFail()->payments()->firstOrFail()->reference_no);
    }

    public function test_last_payment_type_is_protected_and_legacy_delete_archives(): void
    {
        $this->delete('/account/payment-types/GCASH')->assertRedirect('/dashboard');
        $this->assertNotNull(DB::table('payment_types')->where('name_key', 'GCASH')->value('archived_at'));
        $this->patch('/account/payment-types/CASH/archive')->assertSessionHas('payment_type_error');
        $this->assertNull(DB::table('payment_types')->where('name_key', 'CASH')->value('archived_at'));
        $this->assertDatabaseCount('payment_types', 2);
        $this->actingAs($this->employee)->patch('/account/payment-types/GCASH/restore')->assertForbidden();
        $this->patch('/account/payment-types/CASH/archive')->assertForbidden();
    }

    public function test_category_archive_blocks_current_products_and_events_preserves_relationships(): void
    {
        $category = Category::create(['category_name' => 'QA Retired category']);
        $product = $this->product($category, 100, 0);
        $this->patch('/categories/'.$category->id.'/archive')->assertSessionHas('error');
        $this->patch('/products/'.$product->id.'/archive')->assertSessionHasNoErrors();
        $event = Event::create(['name' => 'QA Scheduled', 'price_type' => 'fixed_price', 'value' => 50,
            'scope' => 'categories', 'starts_on' => today()->addDay(), 'is_active' => true]);
        $event->categories()->attach($category);
        $this->patch('/categories/'.$category->id.'/archive')->assertSessionHas('error');

        $this->patch('/events/'.$event->id.'/archive')->assertSessionHasNoErrors();
        $this->delete('/categories/'.$category->id)->assertSessionHas('status');
        $this->assertNotNull($category->fresh()->archived_at);
        $this->assertSame($category->id, $product->fresh()->category_id);
        $this->assertTrue($event->fresh()->categories()->where('categories.id', $category->id)->exists());
        $this->get('/categories')->assertOk()->assertViewHas('categories', fn ($rows) => ! $rows->contains('id', $category->id));
        $this->get('/categories?tab=archive')->assertOk()->assertSee($category->category_name)->assertSee('Restore');
        $this->get('/products/create')->assertOk()->assertViewHas('categories', fn ($rows) => ! $rows->contains('id', $category->id));
        $this->postJson('/products', ['p_name' => 'QA invalid category', 'category_id' => $category->id, 'cost_price' => 20,
            'selling_price' => 100, 'p_quantity' => 0, 'is_active' => 1])->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->postJson('/events', ['name' => 'Invalid', 'price_type' => 'fixed_price', 'value' => 50, 'scope' => 'categories',
            'categories' => [$category->id]])->assertUnprocessable()->assertJsonValidationErrors('categories.0');
        $this->patch('/products/'.$product->id.'/restore')->assertSessionHasErrors('archive');
        $this->patch('/events/'.$event->id.'/restore')->assertSessionHasNoErrors();
        $this->patch('/events/'.$event->id.'/toggle')->assertSessionHasErrors('event');

        $this->actingAs($this->employee)->get('/categories?tab=archive')->assertForbidden();
        $this->patch('/categories/'.$category->id.'/restore')->assertForbidden();
        $this->actingAs($this->admin)->patch('/categories/'.$category->id.'/restore')->assertSessionHasNoErrors();
        $this->assertNull($category->fresh()->archived_at);
        $this->patch('/products/'.$product->id.'/restore')->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->archived_at);
        $this->assertFalse($product->fresh()->is_active);
    }

    public function test_discount_archive_blocks_staff_but_keeps_existing_sale_and_restores_hidden(): void
    {
        $preset = DiscountPreset::create(['name' => 'QA Unique 10 percent', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
        $product = $this->product();
        $payload = $this->salePayload($product, ['method' => 'cash', 'amount' => 90]);
        $payload['order_discount_type'] = 'percent';
        $payload['order_discount_value'] = 10;
        $this->actingAs($this->employee)->postJson('/pos/checkout', $payload)->assertOk();
        $sale = Sale::firstOrFail();
        $this->patch('/discounts/'.$preset->id.'/archive')->assertForbidden();
        $this->actingAs($this->admin)->delete('/discounts/'.$preset->id)->assertSessionHasNoErrors();
        $this->assertNotNull($preset->fresh()->archived_at);
        $this->assertFalse($preset->fresh()->is_active);
        $this->get('/discounts?tab=archive')->assertOk()->assertSee($preset->name)->assertSee('Restore');
        $this->patch('/discounts/'.$preset->id.'/toggle')->assertNotFound();
        $this->actingAs($this->employee)->get('/pos')->assertOk()->assertDontSee($preset->name);
        $payload['client_uuid'] = (string) Str::uuid();
        $this->postJson('/pos/checkout', $payload)->assertUnprocessable()->assertJsonValidationErrors('order_discount_value');
        $this->assertEquals(90, $sale->fresh()->total);
        $this->assertSame(1, Sale::count());
        $this->actingAs($this->admin)->patch('/discounts/'.$preset->id.'/restore')->assertSessionHasNoErrors();
        $this->assertNull($preset->fresh()->archived_at);
        $this->assertFalse($preset->fresh()->is_active);
        $this->patch('/discounts/'.$preset->id.'/toggle')->assertSessionHasNoErrors();
        $this->actingAs($this->employee)->postJson('/pos/checkout', $payload)->assertOk();
        $this->assertSame(2, Sale::count());
    }

    public function test_event_archive_preserves_targets_and_prices_of_completed_sales(): void
    {
        $category = Category::create(['category_name' => 'QA Promotion']);
        $product = $this->product($category);
        $event = Event::create(['name' => 'QA Sale Event', 'price_type' => 'fixed_price', 'value' => 50,
            'scope' => 'selected', 'is_active' => true]);
        $event->categories()->attach($category);
        $event->products()->attach($product);
        $this->assertEquals(50, app(PricingService::class)->effective($product)['price']);
        $this->postJson('/pos/checkout', $this->salePayload($product, ['method' => 'cash', 'amount' => 50]))->assertOk();
        $sale = Sale::firstOrFail();
        $this->actingAs($this->employee)->patch('/events/'.$event->id.'/archive')->assertForbidden();
        $this->actingAs($this->admin)->delete('/events/'.$event->id)->assertSessionHasNoErrors();
        $this->assertNotNull($event->fresh()->archived_at);
        $this->assertFalse($event->fresh()->is_active);
        $this->assertEquals(100, app(PricingService::class)->effective($product)['price']);
        $this->assertEquals(50, $sale->fresh()->total);
        $this->assertSame(1, $event->categories()->count());
        $this->assertSame(1, $event->products()->count());
        $this->get('/events?tab=archive')->assertOk()->assertSee($event->name)->assertSee('Restore');
        $this->patch('/events/'.$event->id.'/toggle')->assertNotFound();
        $this->patch('/events/'.$event->id.'/restore')->assertSessionHasNoErrors();
        $this->assertNull($event->fresh()->archived_at);
        $this->assertFalse($event->fresh()->is_active);
        $this->assertEquals(100, app(PricingService::class)->effective($product)['price']);
        $this->patch('/events/'.$event->id.'/toggle')->assertSessionHasNoErrors();
        $this->assertEquals(50, app(PricingService::class)->effective($product)['price']);
    }
}
