<?php

namespace Tests\Feature;

use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SessionExpiryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('web')->post('/test-expired-session', function () {
            throw new TokenMismatchException;
        });
    }

    public function test_expired_form_redirects_to_login(): void
    {
        $this->post('/test-expired-session')->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Your session has expired. Please log in again.');
    }

    public function test_expired_ajax_returns_login_destination(): void
    {
        $this->postJson('/test-expired-session')->assertStatus(419)
            ->assertJsonPath('redirect', route('login'));
    }
}
