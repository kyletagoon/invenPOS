<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DatabaseBootstrapTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_seeder_loads_and_creates_roles_and_an_admin_requiring_setup(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(2, Role::count());
        $user = User::where('username', 'admin')->sole();
        $this->assertTrue($user->hasRole('admin'));
        $this->assertTrue((bool) $user->must_change_password);
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('account.password.edit'));
    }

    public function test_reseeding_does_not_reset_existing_admin_credentials_or_setup_state(): void
    {
        $user = User::factory()->create(['username' => 'admin', 'password' => 'ExistingStrong12!']);
        $user->forceFill(['must_change_password' => false])->save();
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(1, User::where('username', 'admin')->count());
        $this->assertSame(2, Role::count());
        $this->assertTrue(Hash::check('ExistingStrong12!', $user->fresh()->password));
        $this->assertFalse((bool) $user->fresh()->must_change_password);
    }
}
