<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_login_session_refresh_returns_current_token_without_disabling_csrf(): void
    {
        $this->withSession(['_token' => 'existing-session-token'])->getJson(route('login.session'))
            ->assertOk()->assertJsonPath('token', 'existing-session-token')->assertJsonPath('authenticated', false);
        $response = $this->getJson(route('login.session'))->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('existing-session-token', $response->json('token'));
    }

    public function test_expired_session_message_is_visible_on_login_form(): void
    {
        $this->withSession(['error' => 'Your session has expired. Please log in again.'])
            ->get('/login')->assertOk()->assertSee('Your session has expired. Please log in again.')
            ->assertSee('loginConnectionError')->assertSee('data-session-url', false);
    }

    public function test_refreshing_a_session_does_not_authenticate_or_weaken_invalid_password_checks(): void
    {
        $user = User::factory()->create();
        $this->getJson(route('login.session'))->assertOk()->assertJsonPath('authenticated', false);
        $this->assertGuest();
        $this->post('/login', ['username' => $user->username, 'password' => 'incorrect'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('admin'));

        $response = $this->post('/login', [
            'username' => $user->username,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertTrue($user->fresh()->last_login_at->equalTo(now()));
        $this->get('/admin/users')->assertOk()->assertSee(now()->format('M d, Y h:i A'));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'username' => $user->username,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
        $this->assertNull($user->fresh()->last_login_at);
    }

    public function test_success_notice_appears_once_after_login_and_not_after_failure(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('employee'));
        $this->get('/login')->assertDontSee('id="loginSuccess"', false);
        $this->post('/login', ['username' => $user->username, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('username')->assertSessionMissing('login_success');
        $this->post('/login', ['username' => $user->username, 'password' => 'password'])
            ->assertRedirect('/dashboard')->assertSessionHas('login_success', true);
        $this->get('/dashboard')->assertOk()->assertSee('id="loginSuccess"', false)->assertSee('Login successful');
        $this->get('/dashboard')->assertOk()->assertDontSee('id="loginSuccess"', false);
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
