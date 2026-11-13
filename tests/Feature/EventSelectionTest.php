<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Event;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EventSelectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin', 'web');
        $user = User::factory()->create();
        $user->assignRole('admin');
        $this->actingAs($user);
    }

    private function category(string $name, ?Category $parent = null): Category
    {
        return Category::create(['category_name' => $name, 'parent_id' => $parent?->id]);
    }

    private function product(string $name, ?Category $category = null, bool $active = true): Product
    {
        return Product::create(['p_name' => $name, 'category_id' => $category?->id,
            'cost_price' => 20, 'selling_price' => 100, 'p_quantity' => 10, 'is_active' => $active]);
    }

    private function data(string $scope, array $extra = []): array
    {
        return array_replace(['name' => 'Summer sale', 'price_type' => 'fixed_price', 'value' => 50, 'scope' => $scope], $extra);
    }

    public function test_specific_items_only_discount_checked_products_even_when_categories_are_submitted(): void
    {
        $parent = $this->category('Tops');
        $child = $this->category('Shirts', $parent);
        $selected = $this->product('Chosen shirt', $child);
        $sibling = $this->product('Other shirt', $child);
        $this->post('/events', $this->data('items', ['categories' => [$parent->id], 'products' => [$selected->id]]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $event = Event::firstOrFail();
        $this->assertSame(0, $event->categories()->count());
        $this->assertTrue($event->appliesTo($selected));
        $this->assertFalse($event->appliesTo($sibling));
        $map = app(PricingService::class)->priceMap();
        $this->assertSame(50.0, $map[$selected->id]['price']);
        $this->assertArrayNotHasKey($sibling->id, $map);
        $this->postJson('/pos/checkout', ['items' => [
            ['product_id' => $selected->id, 'quantity' => 1], ['product_id' => $sibling->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 150]]])->assertOk();
        $sale = Sale::firstOrFail();
        $this->assertEquals(150, $sale->total);
        $this->assertEquals(50, $sale->items()->where('product_id', $selected->id)->firstOrFail()->unit_price);
        $this->assertEquals(100, $sale->items()->where('product_id', $sibling->id)->firstOrFail()->unit_price);
    }

    public function test_whole_category_includes_descendants_and_future_subcategories(): void
    {
        $parent = $this->category('Clothing');
        $child = $this->category('Bottoms', $parent);
        $grandchild = $this->category('Jeans', $child);
        $outside = $this->category('Shoes');
        $products = [$this->product('Direct', $parent), $this->product('Bottom', $child), $this->product('Jean', $grandchild)];
        $other = $this->product('Shoe', $outside);
        $this->post('/events', $this->data('category_tree', ['categories' => [$parent->id]]))->assertSessionHasNoErrors();
        $future = $this->category('New subcategory', $parent);
        $products[] = $this->product('New item', $future);
        $map = app(PricingService::class)->priceMap();
        foreach ($products as $product) {
            $this->assertSame(50.0, $map[$product->id]['price']);
        }
        $this->assertArrayNotHasKey($other->id, $map);
        $this->get('/events')->assertOk()->assertSee('including subcategories');
    }

    public function test_subcategory_selection_excludes_its_parent_and_siblings(): void
    {
        $parent = $this->category('Tops');
        $child = $this->category('Shirts', $parent);
        $sibling = $this->category('Jackets', $parent);
        $chosen = $this->product('Shirt', $child);
        $excluded = [$this->product('Top', $parent), $this->product('Jacket', $sibling), $this->product('Uncategorized')];
        $this->post('/events', $this->data('category_tree', ['categories' => [$child->id]]))->assertSessionHasNoErrors();
        $map = app(PricingService::class)->priceMap();
        $this->assertSame(50.0, $map[$chosen->id]['price']);
        foreach ($excluded as $product) {
            $this->assertArrayNotHasKey($product->id, $map);
        }
        $this->get('/events')->assertSee('Tops / Shirts');
    }

    public function test_item_selection_requires_a_checked_active_product(): void
    {
        $category = $this->category('Tops');
        $inactive = $this->product('Inactive shirt', $category, false);
        $this->post('/events', $this->data('items', ['categories' => [$category->id]]))->assertSessionHasErrors('products');
        $this->post('/events', $this->data('items', ['products' => [$inactive->id]]))->assertSessionHasErrors('products.0');
        $this->post('/events', $this->data('items', ['products' => [99999]]))->assertSessionHasErrors('products.0');
        $this->post('/events', $this->data('category_tree'))->assertSessionHasErrors('categories');
        $this->assertSame(0, Event::count());
    }

    public function test_uncategorized_products_can_be_selected_without_broadening_the_event(): void
    {
        $a = $this->product('Chosen uncategorized');
        $b = $this->product('Other uncategorized');
        $this->post('/events', $this->data('items', ['products' => [$a->id]]))->assertSessionHasNoErrors();
        $this->assertTrue(Event::firstOrFail()->appliesTo($a));
        $this->assertFalse(Event::firstOrFail()->appliesTo($b));
    }

    public function test_existing_category_and_mixed_events_keep_their_original_coverage(): void
    {
        $parent = $this->category('Tops');
        $child = $this->category('Shirts', $parent);
        $direct = $this->product('Direct top', $parent);
        $descendant = $this->product('Child shirt', $child);
        $extra = $this->product('Explicit item');
        $event = Event::create($this->data('categories') + ['is_active' => true]);
        $event->categories()->attach($parent->id);
        $this->assertTrue($event->appliesTo($direct));
        $this->assertFalse($event->appliesTo($descendant));
        $event->update(['scope' => 'selected']);
        $event->products()->attach($extra->id);
        $event->refresh();
        $this->assertTrue($event->appliesTo($direct));
        $this->assertTrue($event->appliesTo($extra));
        $this->assertFalse($event->appliesTo($descendant));
    }

    public function test_price_limits_and_schedules_still_apply_to_new_selection_modes(): void
    {
        $category = $this->category('Tops');
        $product = $this->product('Shirt', $category);
        $this->post('/events', $this->data('category_tree', ['categories' => [$category->id], 'price_type' => 'percent_off', 'value' => 101]))->assertSessionHasErrors('value');
        $this->post('/events', $this->data('items', ['products' => [$product->id], 'value' => 200]))->assertSessionHasNoErrors();
        $this->assertSame([], app(PricingService::class)->priceMap());
        Event::query()->update(['value' => 50, 'starts_on' => today()->addDay()]);
        $this->assertSame([], app(PricingService::class)->priceMap());
        Event::query()->update(['starts_on' => null, 'is_active' => false]);
        $this->assertSame([], app(PricingService::class)->priceMap());
    }
}
