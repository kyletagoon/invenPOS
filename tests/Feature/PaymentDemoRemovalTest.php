<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PaymentDemoRemovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_simulator_is_removed_even_when_an_old_enable_flag_is_set(): void
    {
        Role::findOrCreate('admin', 'web');
        $user = User::factory()->create();
        $user->assignRole('admin');
        config(['payment-demo.enabled' => true]);
        $this->actingAs($user)->get('/pos')->assertOk()
            ->assertDontSee('Payment simulation — no real sale')
            ->assertSee('Manual verification required.');
        $id = '00000000-0000-0000-0000-000000000000';
        $this->get('/payment-demo')->assertNotFound();
        $this->postJson('/payment-demo', ['amount' => 550, 'wallet' => 'qrph'])->assertNotFound();
        foreach (['wallet', 'status', 'qr', 'receipt'] as $path) {
            $this->get('/payment-demo/'.$id.'/'.$path)->assertNotFound();
        }
        $this->postJson('/payment-demo/'.$id.'/simulate', ['outcome' => 'succeeded'])->assertNotFound();
    }
}
