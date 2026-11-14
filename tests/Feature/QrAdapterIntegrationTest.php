<?php

namespace Tests\Feature;

use App\Adapters\BaconQrSvgAdapter;
use App\Contracts\QrSvgGenerator;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class QrAdapterIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::findOrCreate('admin', 'web');
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    public function test_label_and_receipt_use_an_injected_generator_without_library_knowledge(): void
    {
        $user = $this->admin();
        $product = Product::create(['sku' => 'ADAPTER-SKU', 'p_name' => 'Adapter item', 'selling_price' => 100]);
        $sale = Sale::create(['receipt_no' => 'R-ADAPTER', 'user_id' => $user->id, 'subtotal' => 100, 'total' => 100, 'status' => 'completed']);
        $generator = Mockery::mock(QrSvgGenerator::class);
        $generator->shouldReceive('svg')->once()->with('ADAPTER-SKU', 140)->andReturn('<svg id="alternate-label"></svg>');
        $generator->shouldReceive('svg')->once()->with('R-ADAPTER', 130)->andReturn('<svg id="alternate-receipt"></svg>');
        $this->app->instance(QrSvgGenerator::class, $generator);

        $this->actingAs($user)->getJson('/products/'.$product->id.'/label')->assertOk()->assertExactJson([
            'name' => 'Adapter item', 'price' => '100.00', 'sku' => 'ADAPTER-SKU', 'svg' => '<svg id="alternate-label"></svg>',
        ]);
        $this->get('/pos/receipts/'.$sale->id)->assertOk()->assertSee('<svg id="alternate-receipt"></svg>', false);
    }

    public function test_label_keeps_the_id_fallback_when_a_legacy_product_has_no_sku(): void
    {
        $product = Product::create(['p_name' => 'Legacy item', 'selling_price' => 75]);
        $product->forceFill(['sku' => null])->saveQuietly();
        $generator = Mockery::mock(QrSvgGenerator::class);
        $generator->shouldReceive('svg')->once()->with((string) $product->id, 140)->andReturn('<svg id="fallback"></svg>');
        $this->app->instance(QrSvgGenerator::class, $generator);
        $this->actingAs($this->admin())->getJson('/products/'.$product->id.'/label')
            ->assertOk()->assertJsonPath('svg', '<svg id="fallback"></svg>');
    }

    public function test_container_defaults_to_real_adapter_for_both_clients(): void
    {
        $this->assertInstanceOf(BaconQrSvgAdapter::class, app(QrSvgGenerator::class));
        $user = $this->admin();
        $product = Product::create(['p_name' => 'Real QR item', 'selling_price' => 50]);
        $sale = Sale::create(['receipt_no' => 'R-REAL-QR', 'user_id' => $user->id, 'subtotal' => 50, 'total' => 50, 'status' => 'completed']);
        $response = $this->actingAs($user)->getJson('/products/'.$product->id.'/label')->assertOk();
        $this->assertStringContainsString('width="140"', $response->json('svg'));
        $this->assertStringNotContainsString('<?xml', $response->json('svg'));
        $this->get('/pos/receipts/'.$sale->id)->assertOk()->assertSee('width="130"', false);
    }
}
