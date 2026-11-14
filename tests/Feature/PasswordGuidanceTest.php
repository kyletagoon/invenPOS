<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PasswordGuidanceTest extends TestCase
{
    use RefreshDatabase;

    public static function roles(): array
    {
        return ['admin' => ['admin'], 'employee' => ['employee']];
    }

    #[DataProvider('roles')]
    public function test_first_login_shows_all_existing_rules_for_both_roles_and_server_enforces_them(string $role): void
    {
        Role::findOrCreate($role, 'web');
        $user = User::factory()->create();
        $user->forceFill(['must_change_password' => true])->save();
        $user->assignRole($role);
        $this->actingAs($user)->get('/account/password')->assertOk()
            ->assertSee('data-password-rule="min"', false)
            ->assertSee('data-password-rule="lower"', false)
            ->assertSee('data-password-rule="upper"', false)
            ->assertSee('data-password-rule="numbers"', false)
            ->assertSee('data-password-rule="symbols"', false)
            ->assertSee('data-password-rule="match"', false);
        $this->put('/account/password', ['password' => 'password', 'password_confirmation' => 'password'])
            ->assertSessionHasErrors('password');
        $this->assertTrue((bool) $user->fresh()->must_change_password);
        $this->put('/account/password', ['password' => 'School123!', 'password_confirmation' => 'School123!'])
            ->assertSessionHasNoErrors()->assertRedirect('/dashboard');
        $this->assertFalse((bool) $user->fresh()->must_change_password);
    }

    public function test_normal_account_and_profile_show_existing_default_policy(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['/account', '/profile'] as $url) {
            $this->get($url)->assertOk()->assertSee('data-password-rule="min"', false)
                ->assertSee('data-password-rule="match"', false)
                ->assertDontSee('data-password-rule="upper"', false);
        }
    }

    public function test_reset_password_page_has_live_checklist_without_changing_server_defaults(): void
    {
        $this->get('/reset-password/example-token?email=qa@example.test')->assertOk()
            ->assertSee('data-password-rule="min"', false)->assertSee('data-password-rule="match"', false)
            ->assertDontSee('data-password-rule="upper"', false);
    }
}
