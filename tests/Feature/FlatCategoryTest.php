<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Event;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FlatCategoryTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        Role::findOrCreate('admin', 'web');
        $user = User::factory()->create();
        $user->assignRole('admin');
        $this->actingAs($user);

        return $user;
    }

    private function product(int $categoryId, string $name = 'Shirt', bool $active = true): Product
    {
        return Product::create(['p_name' => $name, 'category_id' => $categoryId, 'cost_price' => 20,
            'selling_price' => 100, 'p_quantity' => 10, 'is_active' => $active]);
    }

    public function test_category_list_retains_product_counts_without_hierarchy_controls(): void
    {
        $this->user();
        $category = Category::create(['category_name' => 'Tops']);
        $this->product($category->id);
        $this->product($category->id, 'Inactive shirt', false);
        $this->get('/categories')->assertOk()->assertSee('2 products')
            ->assertDontSee('Parent Category')->assertDontSee('name="parent_id"', false)
            ->assertViewHas('categories', fn ($categories) => $categories->first()->products_count === 2);
        $this->postJson('/categories', ['category_name' => 'Nested', 'parent_id' => $category->id])
            ->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $this->post('/categories', ['category_name' => 'Shoes'])->assertSessionHasNoErrors();
        $this->put('/categories/'.$category->id, ['category_name' => 'Clothing'])->assertSessionHasNoErrors();
        $this->delete('/categories/'.$category->id)->assertSessionHas('error');
        $this->assertSame(2, Category::count());
    }

    public function test_products_pos_damaged_events_and_exchange_use_flat_categories(): void
    {
        $this->user();
        $tops = Category::create(['category_name' => 'Tops']);
        $shoes = Category::create(['category_name' => 'Shoes']);
        $shirt = $this->product($tops->id, 'Blue shirt');
        $this->product($shoes->id, 'Boots');
        foreach (['/products/create', '/products/'.$shirt->id.'/edit', '/damaged', '/events'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Subcategory')->assertDontSee('Main Category');
        }
        $this->get('/products?category_id='.$tops->id)->assertOk()->assertSee('Blue shirt')->assertDontSee('Boots')
            ->assertDontSee('name="sub_cat"', false)->assertDontSee('name="main_cat"', false);
        $this->get('/pos')->assertOk()->assertViewHas('products', fn ($products) => $products->firstWhere('id', $shirt->id)['category_id'] === $tops->id);
        $this->put('/products/'.$shirt->id, ['p_name' => 'Blue shirt', 'cost_price' => 20,
            'selling_price' => 100, 'category_id' => $shoes->id, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame($shoes->id, $shirt->fresh()->category_id);
        $this->assertSame(10, $shirt->fresh()->p_quantity);
    }

    public function test_upgrade_merges_products_preserves_event_coverage_and_can_restore_snapshot(): void
    {
        $migration = require database_path('migrations/2026_11_16_000001_flatten_product_categories.php');
        $migration->down();
        $root = DB::table('categories')->insertGetId(['category_name' => 'Bottoms']);
        $child = DB::table('categories')->insertGetId(['category_name' => 'Jeans', 'parent_id' => $root]);
        $nested = DB::table('categories')->insertGetId(['category_name' => 'Slim jeans', 'parent_id' => $child]);
        $other = DB::table('categories')->insertGetId(['category_name' => 'Shoes']);
        $direct = $this->product($root, 'Direct bottom');
        $jeans = $this->product($child, 'Blue jeans');
        $slim = $this->product($nested, 'Slim', false);
        $shoe = $this->product($other, 'Boot');
        $sku = $jeans->sku;
        $expected = [];
        foreach ([['categories', $root, [$direct->id]], ['categories', $child, [$jeans->id]],
            ['category_tree', $root, [$direct->id, $jeans->id, $slim->id]],
            ['selected', $child, [$jeans->id, $shoe->id]]] as [$scope, $categoryId, $ids]) {
            $event = Event::create(['name' => 'Legacy '.$scope, 'price_type' => 'fixed_price', 'value' => 50,
                'scope' => $scope, 'is_active' => true]);
            $event->categories()->attach($categoryId);
            if ($scope === 'selected') {
                $event->products()->attach($shoe->id);
            }
            $expected[$event->id] = $ids;
        }
        $migration->up();
        $this->assertSame(2, Category::count());
        $this->assertSame(3, Category::withCount('products')->findOrFail($root)->products_count);
        $this->assertSame($root, $jeans->fresh()->category_id);
        $this->assertSame($root, $slim->fresh()->category_id);
        $this->assertSame(10, $jeans->fresh()->p_quantity);
        $this->assertSame($sku, $jeans->fresh()->sku);
        foreach ($expected as $id => $ids) {
            $event = Event::with('products', 'categories')->findOrFail($id);
            $this->assertSame('items', $event->scope);
            $actual = $event->products->modelKeys();
            sort($ids);
            sort($actual);
            $this->assertSame($ids, $actual);
            $this->assertCount(0, $event->categories);
        }
        $future = $this->product($root, 'New bottom');
        foreach (Event::all() as $event) {
            $this->assertFalse($event->appliesTo($future));
        }
        $migration->down();
        $this->assertSame(4, Category::count());
        $this->assertSame($child, $jeans->fresh()->category_id);
        $this->assertSame($nested, $slim->fresh()->category_id);
        $this->assertSame($root, $future->fresh()->category_id);
        $this->assertSame($root, DB::table('categories')->where('id', $child)->value('parent_id'));
        $this->assertSame('category_tree', Event::where('name', 'Legacy category_tree')->firstOrFail()->scope);
        $this->assertFalse(Schema::hasTable('category_flattening_archives'));
    }
}
