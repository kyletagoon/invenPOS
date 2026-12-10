<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TunnelHttpsTest extends TestCase
{
    use RefreshDatabase;

    public function test_tunnel_login_assets_and_session_urls_are_https(): void
    {
        $this->withoutVite();
        config(['app.asset_url' => null, 'session.domain' => null]);
        $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->get('http://demo.trycloudflare.com/login')
            ->assertOk()
            ->assertSee('https://demo.trycloudflare.com/css/frontend/login.css', false)
            ->assertSee('action="https://demo.trycloudflare.com/login"', false)
            ->assertDontSee('http://demo.trycloudflare.com/', false);
        $cookies = $response->headers->getCookies();
        $this->assertNotEmpty($cookies);
        foreach ($cookies as $cookie) {
            $this->assertTrue($cookie->isSecure());
        }
    }

    public function test_untrusted_network_peer_cannot_spoof_https(): void
    {
        $this->withoutVite();
        $this->withServerVariables(['REMOTE_ADDR' => '192.168.18.50'])
            ->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->get('http://192.168.18.121:8000/login')
            ->assertOk()
            ->assertSee('http://192.168.18.121:8000/css/frontend/login.css', false);
    }

    public function test_localhost_still_uses_http(): void
    {
        $this->withoutVite();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('http://localhost:8000/login')
            ->assertOk()
            ->assertSee('http://localhost:8000/css/frontend/login.css', false);
    }

    public function test_tunnel_login_and_logout_keep_authentication(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('employee'));
        $this->withServerVariables(['REMOTE_ADDR' => '::1'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'untrusted.example']);
        $origin = 'http://demo.ngrok-free.app';
        $this->getJson($origin.'/login/session')->assertOk()->assertJsonPath('authenticated', false);
        $this->post($origin.'/login', ['username' => $user->username, 'password' => 'password'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->getJson($origin.'/login/session')->assertOk()->assertJsonPath('authenticated', true);
        $this->post($origin.'/logout')->assertRedirect('https://demo.ngrok-free.app');
        $this->assertGuest();
    }
}
