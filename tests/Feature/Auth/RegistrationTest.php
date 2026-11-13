<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_screen_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_public_registration_cannot_create_accounts(): void
    {
        $this->post('/register', ['name' => 'Test User', 'username' => 'test', 'email' => 'test@example.com',
            'password' => 'password', 'password_confirmation' => 'password'])->assertNotFound();
        $this->assertGuest();
        $this->assertSame(0, User::count());
    }
}
