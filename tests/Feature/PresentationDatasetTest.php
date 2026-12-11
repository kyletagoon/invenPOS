<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ExpenseRequest;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\CashService;
use App\Services\CheckoutService;
use App\Services\Presentation\BoutiqueDataset;
use App\Services\Presentation\DatabaseBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use PDO;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PresentationDatasetTest extends TestCase
{
    use RefreshDatabase;

    private function accounts(): array
    {
        $admin = User::factory()->create(['name' => 'Existing Manager']);
        $staff = User::factory()->create(['name' => 'Existing Staff']);
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $staff->assignRole(Role::findOrCreate('employee', 'web'));

        return [$admin, $staff];
    }

    public function test_command_preview_and_wrong_database_leave_records_untouched(): void
    {
        $this->accounts();
        Category::create(['category_name' => 'Old testing category']);
        $this->artisan('presentation:prepare', ['--database-name' => 'wrong', '--apply' => true])->assertFailed();
        $this->artisan('presentation:prepare', ['--database-name' => DB::connection()->getDatabaseName()])->assertSuccessful();
        $this->assertDatabaseCount('categories', 1);
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_dataset_preserves_every_account_and_reconciles_stock_sales_and_cash(): void
    {
        Notification::fake();
        [$admin, $staff] = $this->accounts();
        $before = DB::table('users')->orderBy('id')->get()->toJson();
        $roles = DB::table('model_has_roles')->orderBy('model_id')->get()->toJson();
        $old = Category::create(['category_name' => 'Test category to remove']);
        Product::create(['p_name' => 'asdf-test', 'category_id' => $old->id, 'p_quantity' => 999, 'selling_price' => 1]);
        $result = app(BoutiqueDataset::class)->replace();
        $this->assertSame($before, DB::table('users')->orderBy('id')->get()->toJson());
        $this->assertSame($roles, DB::table('model_has_roles')->orderBy('model_id')->get()->toJson());
        $this->assertDatabaseMissing('products', ['p_name' => 'asdf-test']);
        $this->assertSame(36, $result['products']);
        $this->assertSame(6, $result['categories']);
        $this->assertEquals(531, $result['units']);
        $this->assertSame(4, $result['low_stock']);
        $this->assertDatabaseCount('stock_requests', 0);
        $this->assertSame(36, Product::whereNotNull('image_path')->count());
        $this->assertDatabaseCount('sales', 28);
        $this->assertSame(14, Sale::selectRaw('DATE(created_at) as day')->groupBy('day')->get()->count());
        $this->assertSame(2, Sale::whereDate('created_at', today())->count());
        $this->assertFalse(Sale::where('created_at', '>', now())->exists());
        $this->assertEquals(Sale::sum('total'), DB::table('payments')->sum('amount'));
        foreach (Product::with([])->get() as $product) {
            $this->assertEquals($product->p_quantity, DB::table('stock_movements')->where('product_id', $product->id)->sum('quantity_change'));
        }
        foreach (range(13, 1) as $day) {
            $this->assertEquals(1000, app(CashService::class)->figures(today()->subDays($day))['on_hand']);
        }
        $this->assertTrue(ExpenseRequest::where('requested_by', $staff->id)->where('status', 'pending')->exists());
        $this->actingAs($admin)->get('/dashboard')->assertOk();
        $this->get('/low-stock')->assertOk()->assertSee('Knit Sleeveless Top');
        Notification::assertNothingSent();
        // Replacement is intentional and repeatable; it must never append duplicates.
        app(BoutiqueDataset::class)->replace();
        $this->assertDatabaseCount('sales', 28);
        $this->assertDatabaseCount('products', 36);
        $this->assertSame($before, DB::table('users')->orderBy('id')->get()->toJson());
    }

    public function test_picture_refresh_clears_approvals_without_reseeding_stock_or_history(): void
    {
        [$admin, $staff] = $this->accounts();
        $dataset = app(BoutiqueDataset::class);
        $dataset->replace();
        $product = Product::firstOrFail();
        $product->forceFill(['p_quantity' => 7, 'image_path' => null])->saveQuietly();
        StockRequest::create(['product_id' => $product->id, 'requested_by' => $staff->id, 'quantity_change' => 12, 'status' => 'pending']);
        $sales = DB::table('sales')->orderBy('id')->get()->toJson();
        $users = DB::table('users')->orderBy('id')->get()->toJson();
        $cash = app(CashService::class)->figures(today())['on_hand'];
        $result = $dataset->refreshImages();
        $this->assertSame(36, $result['pictures_updated']);
        $this->assertSame(1, $result['stock_approvals_removed']);
        $this->assertDatabaseCount('stock_requests', 0);
        $this->assertSame(7, (int) $product->fresh()->p_quantity);
        $this->assertSame($sales, DB::table('sales')->orderBy('id')->get()->toJson());
        $this->assertSame($users, DB::table('users')->orderBy('id')->get()->toJson());
        $this->assertEquals($cash, app(CashService::class)->figures(today())['on_hand']);
        foreach (Product::all() as $item) {
            $this->assertStringContainsString('/images/presentation/catalogue.svg#'.$item->sku, $item->image_url);
            $this->assertStringContainsString('id="'.$item->sku.'"', file_get_contents(public_path('images/presentation/catalogue.svg')));
        }
        $product->forceFill(['image_path' => 'products/normal-upload.jpg'])->saveQuietly();
        $this->assertStringContainsString('/storage/products/normal-upload.jpg', $product->fresh()->image_url);
    }

    public function test_picture_refresh_refuses_incomplete_catalogues_before_deleting_requests(): void
    {
        [$admin, $staff] = $this->accounts();
        $product = Product::create(['p_name' => 'Existing product', 'p_quantity' => 9, 'selling_price' => 100]);
        StockRequest::create(['product_id' => $product->id, 'requested_by' => $staff->id, 'quantity_change' => 12]);
        try {
            app(BoutiqueDataset::class)->refreshImages();
            $this->fail('Expected incomplete catalogue rejection');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('complete presentation catalogue', $error->getMessage());
        }
        $this->assertDatabaseCount('stock_requests', 1);
        $this->assertSame(9, (int) $product->fresh()->p_quantity);
    }

    public function test_failed_backup_never_deletes_business_data_and_restores_maintenance(): void
    {
        $this->accounts();
        Category::create(['category_name' => 'Keep if backup fails']);
        $this->mock(DatabaseBackup::class, fn (MockInterface $mock) => $mock->shouldReceive('create')->once()->andThrow(new RuntimeException('Simulated full disk')));
        $this->artisan('presentation:prepare', ['--database-name' => DB::connection()->getDatabaseName(), '--apply' => true])->assertFailed();
        $this->assertDatabaseHas('categories', ['category_name' => 'Keep if backup fails']);
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_mid_seed_failure_rolls_back_deletions_and_leaves_accounts_unchanged(): void
    {
        $this->accounts();
        Category::create(['category_name' => 'Original catalogue']);
        $before = DB::table('users')->get()->toJson();
        $this->mock(CheckoutService::class, fn (MockInterface $mock) => $mock->shouldReceive('checkout')->andThrow(new RuntimeException('Simulated history failure')));
        try {
            app(BoutiqueDataset::class)->replace();
            $this->fail('Expected simulated failure');
        } catch (RuntimeException $error) {
            $this->assertSame('Simulated history failure', $error->getMessage());
        }
        $this->assertDatabaseHas('categories', ['category_name' => 'Original catalogue']);
        $this->assertDatabaseCount('categories', 1);
        $this->assertDatabaseCount('products', 0);
        $this->assertSame($before, DB::table('users')->get()->toJson());
    }

    public function test_sqlite_backup_restores_accounts_unicode_binary_text_and_indexes(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite SQL format; separate MySQL restore probe covers that engine.');
        }
        [$admin] = $this->accounts();
        Category::create(['category_name' => "Women's wear - Piña"]);
        DB::table('cache')->insert(['key' => 'binary-probe', 'value' => "first\0last", 'expiration' => 999999999]);
        $path = app(DatabaseBackup::class)->create();
        try {
            $restored = new PDO('sqlite::memory:');
            $restored->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $restored->exec(file_get_contents($path));
            $this->assertSame($admin->getRawOriginal('password'), $restored->query('SELECT password FROM users WHERE id='.$admin->id)->fetchColumn());
            $this->assertSame("Women's wear - Piña", $restored->query('SELECT category_name FROM categories')->fetchColumn());
            $this->assertSame("first\0last", $restored->query("SELECT value FROM cache WHERE key='binary-probe'")->fetchColumn());
            $this->assertNotEmpty($restored->query("PRAGMA index_list('users')")->fetchAll());
        } finally {
            unlink($path);
        }
    }
}
