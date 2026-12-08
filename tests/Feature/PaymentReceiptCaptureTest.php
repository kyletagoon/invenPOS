<?php

namespace Tests\Feature;

use App\Contracts\PaymentReferenceRepository;
use App\Models\Payment;
use App\Models\PaymentEvidence;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\PaymentReference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PaymentReceiptCaptureTest extends TestCase
{
    use RefreshDatabase;

    private int $images = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('payment_receipts');
    }

    private function user(string $role = 'employee'): User
    {
        Role::findOrCreate($role, 'web');
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }

    private function proof(User $u, string $method = 'gcash', ?string $type = null, ?UploadedFile $file = null): array
    {
        return $this->actingAs($u)->post('/payment-evidence', ['method' => $method, 'other_type' => $type,
            'receipt' => $file ?? UploadedFile::fake()->image('proof.jpg', 100, 100 + (++$this->images))])->assertCreated()->json();
    }

    private function product(): Product
    {
        return Product::create(['p_name' => 'Test shirt', 'selling_price' => 100, 'p_quantity' => 20, 'is_active' => true]);
    }

    private function payload(Product $product, array $proof, string $method = 'gcash', string $ref = '1234567890123'): array
    {
        return ['client_uuid' => (string) Str::uuid(), 'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => $method, 'amount' => 100, 'reference_no' => $ref, 'receipt_evidence_id' => $proof['id'], 'manually_verified' => true]]];
    }

    public function test_private_image_upload_and_access_require_authorization(): void
    {
        $this->postJson('/payment-evidence', [])->assertUnauthorized();
        $owner = $this->user();
        $proof = $this->proof($owner);
        $row = PaymentEvidence::findOrFail($proof['id']);
        Storage::disk('payment_receipts')->assertExists($row->image_path);
        $this->assertArrayNotHasKey('image_path', $proof);
        $image = $this->get($proof['url'])->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($row->image_hash, hash('sha256', $image->streamedContent()));
        $this->actingAs($this->user())->get($proof['url'])->assertForbidden();
        $this->actingAs($this->user('admin'))->get($proof['url'])->assertOk();
    }

    public function test_upload_rejects_non_images_and_missing_other_type(): void
    {
        $this->actingAs($this->user());
        $this->post('/payment-evidence', ['method' => 'gcash', 'receipt' => UploadedFile::fake()->create('bad.svg', 1, 'image/svg+xml')], ['Accept' => 'application/json'])->assertStatus(422);
        $this->post('/payment-evidence', ['method' => 'other', 'receipt' => UploadedFile::fake()->image('proof.jpg')], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('other_type');
        $this->assertSame(0, PaymentEvidence::count());
    }

    public function test_electronic_checkout_requires_explicit_cashier_confirmation(): void
    {
        $u = $this->user();
        $p = $this->product();
        $this->actingAs($u);
        $this->postJson('/pos/checkout', ['items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'gcash', 'amount' => 100, 'reference_no' => '1234567890123']]])
            ->assertStatus(422)->assertJsonValidationErrors(['payments.0.manually_verified']);
        $proof = $this->proof($u);
        $payload = $this->payload($p, $proof);
        $payload['payments'][0]['manually_verified'] = false;
        $this->postJson('/pos/checkout', $payload)->assertStatus(422);
        $this->assertSame(0, Sale::count());
        $this->assertSame(20, $p->fresh()->p_quantity);
    }

    public function test_all_electronic_methods_work_without_an_image(): void
    {
        $u = $this->user();
        $p = $this->product();
        $this->actingAs($u);
        foreach (['gcash', 'maya', 'bank_transfer', 'card', 'other'] as $index => $method) {
            $payment = ['method' => $method, 'amount' => 100,
                'reference_no' => in_array($method, ['gcash', 'maya', 'other'], true) ? '001234567890' : 'FULL-1234567890'.$index, 'manually_verified' => true];
            if ($method === 'other') {
                $payment['other_type'] = 'PayPal';
            }
            $this->postJson('/pos/checkout', ['items' => [['product_id' => $p->id, 'quantity' => 1]],
                'payments' => [$payment]])->assertOk();
        }
        $this->assertSame(5, Payment::whereNull('receipt_evidence_id')->where('manually_verified_by', $u->id)->count());
        $this->assertSame(15, $p->fresh()->p_quantity);
        $this->postJson('/pos/checkout', ['items' => [['product_id' => $p->id, 'quantity' => 1]],
            'payments' => [['method' => 'gcash', 'amount' => 100, 'manually_verified' => true]]])->assertStatus(422);
        $this->postJson('/pos/checkout', ['items' => [['product_id' => $p->id, 'quantity' => 1]],
            'payments' => [['method' => 'gcash', 'amount' => 100, 'reference_no' => 'FULL-12345678900', 'manually_verified' => true]]])->assertStatus(422);
        $this->get('/pos')->assertOk()->assertDontSee('id="receiptCapture"', false)->assertDontSee('Upload receipt');
    }

    public function test_checkout_rejects_fractional_centavos_and_mixed_wallet_references(): void
    {
        $this->actingAs($this->user());
        $product = $this->product();
        $items = [['product_id' => $product->id, 'quantity' => 1]];
        foreach (['gcash', 'maya'] as $method) {
            foreach (['12ABC345', '123-456', '123 456', '12345', str_repeat('1', 41)] as $reference) {
                $this->postJson('/pos/checkout', ['items' => $items, 'payments' => [[
                    'method' => $method, 'reference_no' => $reference, 'amount' => 100, 'manually_verified' => true,
                ]]])->assertUnprocessable()->assertJsonValidationErrors('payments');
            }
        }
        $this->postJson('/pos/checkout', ['items' => $items, 'payments' => [['method' => 'cash', 'amount' => 100.005]]])
            ->assertUnprocessable()->assertJsonValidationErrors('payments.0.amount');
        $this->assertSame(0, Sale::count());
        $this->assertSame(20, $product->fresh()->p_quantity);
    }

    public function test_all_electronic_methods_store_full_reference_proof_and_manual_audit(): void
    {
        $u = $this->user();
        $p = $this->product();
        foreach (['gcash', 'maya', 'bank_transfer', 'card', 'other'] as $index => $method) {
            $proof = $this->proof($u, $method, $method === 'other' ? 'PayPal' : null);
            $reference = in_array($method, ['gcash', 'maya', 'other'], true) ? '001234567890' : 'AB-1234567890'.$index;
            $payload = $this->payload($p, $proof, $method, $reference);
            if ($method === 'other') {
                $payload['payments'][0]['other_type'] = 'PayPal';
            }
            $response = $this->postJson('/pos/checkout', $payload)->assertOk();
            $payment = Payment::where('receipt_evidence_id', $proof['id'])->firstOrFail();
            $this->assertStringContainsString($reference, $payment->reference_no);
            $this->assertSame($u->id, $payment->manually_verified_by);
            $this->assertNotNull($payment->manually_verified_at);
            $this->assertNotNull($payment->reference_key);
            $this->get($response->json('receipt_url'))->assertOk()->assertSee('payment receipt image')->assertSee('Manually verified by cashier')
                ->assertSee(PaymentReference::masked($payment->reference_no))->assertDontSee($reference);
        }
        $this->assertSame(5, Sale::count());
        $this->assertSame(15, $p->fresh()->p_quantity);
    }

    public function test_foreign_wrong_method_and_expired_proof_roll_back_checkout(): void
    {
        $u = $this->user();
        $other = $this->user();
        $p = $this->product();
        $foreign = $this->proof($other);
        $this->actingAs($u)->postJson('/pos/checkout', $this->payload($p, $foreign))->assertStatus(422);
        $proof = $this->proof($u, 'maya');
        $this->postJson('/pos/checkout', $this->payload($p, $proof))->assertStatus(422);
        $proof = $this->proof($u);
        PaymentEvidence::whereKey($proof['id'])->update(['created_at' => now()->subHours(25)]);
        $this->postJson('/pos/checkout', $this->payload($p, $proof))->assertStatus(422);
        $this->assertSame(0, Sale::count());
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(20, $p->fresh()->p_quantity);
    }

    public function test_reference_matching_ignores_case_spaces_and_separators(): void
    {
        $u = $this->user();
        $p = $this->product();
        $first = $this->proof($u, 'card');
        $this->postJson('/pos/checkout', $this->payload($p, $first, 'card', 'AB-1234567890'))->assertOk();
        $second = $this->proof($u, 'card');
        $this->postJson('/pos/checkout', $this->payload($p, $second, 'card', 'ab 1234567890'))->assertStatus(422);
        $this->assertSame(1, Sale::count());
        $this->assertSame(19, $p->fresh()->p_quantity);
    }

    public function test_same_image_cannot_be_reused_even_with_different_reference(): void
    {
        $u = $this->user();
        $p = $this->product();
        $first = $this->proof($u);
        $row = PaymentEvidence::find($first['id']);
        $bytes = Storage::disk('payment_receipts')->get($row->image_path);
        $second = $this->proof($u, 'gcash', null, UploadedFile::fake()->createWithContent('copy.jpg', $bytes));
        $this->postJson('/pos/checkout', $this->payload($p, $first))->assertOk();
        $this->postJson('/pos/checkout', $this->payload($p, $second, 'gcash', '9999999999999'))->assertStatus(422);
        $this->post('/payment-evidence', ['method' => 'gcash', 'receipt' => UploadedFile::fake()->createWithContent('again.jpg', $bytes)], ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertSame(1, Sale::count());
    }

    public function test_split_electronic_payments_need_distinct_receipts(): void
    {
        $u = $this->user();
        $p = $this->product();
        $a = $this->proof($u);
        $b = $this->proof($u, 'maya');
        $payload = $this->payload($p, $a);
        $payload['payments'][0]['amount'] = 40;
        $payload['payments'][] = ['method' => 'maya', 'amount' => 60, 'reference_no' => '9876543210987', 'receipt_evidence_id' => $b['id'], 'manually_verified' => true];
        $this->postJson('/pos/checkout', $payload)->assertOk();
        $this->assertSame(2, Payment::count());
        $this->assertSame(1, Sale::count());
    }

    public function test_duplicate_image_in_same_sale_rolls_back_everything(): void
    {
        $u = $this->user();
        $p = $this->product();
        $a = $this->proof($u);
        $row = PaymentEvidence::find($a['id']);
        $bytes = Storage::disk('payment_receipts')->get($row->image_path);
        $b = $this->proof($u, 'maya', null, UploadedFile::fake()->createWithContent('duplicate.jpg', $bytes));
        $payload = $this->payload($p, $a);
        $payload['payments'][0]['amount'] = 40;
        $payload['payments'][] = ['method' => 'maya', 'amount' => 60, 'reference_no' => '9876543210987', 'receipt_evidence_id' => $b['id'], 'manually_verified' => true];
        $this->postJson('/pos/checkout', $payload)->assertStatus(422);
        $this->assertSame(0, Sale::count());
        $this->assertSame(0, Payment::count());
        $this->assertSame(20, $p->fresh()->p_quantity);
    }

    public function test_same_checkout_retry_is_idempotent_and_cash_needs_no_image(): void
    {
        $u = $this->user();
        $p = $this->product();
        $proof = $this->proof($u);
        $payload = $this->payload($p, $proof);
        $first = $this->postJson('/pos/checkout', $payload)->assertOk();
        $second = $this->postJson('/pos/checkout', $payload)->assertOk();
        $this->assertSame($first->json('receipt_no'), $second->json('receipt_no'));
        $this->assertSame(1, Sale::count());
        $this->postJson('/pos/checkout', ['items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 100]]])->assertOk();
        $this->assertSame(2, Sale::count());
        $this->assertSame(18, $p->fresh()->p_quantity);
    }

    public function test_prune_deletes_only_expired_unused_drafts(): void
    {
        $u = $this->user();
        $p = $this->product();
        $unused = $this->proof($u);
        $used = $this->proof($u);
        $this->postJson('/pos/checkout', $this->payload($p, $used))->assertOk();
        PaymentEvidence::query()->update(['created_at' => now()->subHours(25)]);
        $unusedRow = PaymentEvidence::find($unused['id']);
        $usedRow = PaymentEvidence::find($used['id']);
        $this->artisan('payment-evidence:prune')->assertSuccessful();
        $this->assertNull($unusedRow->fresh());
        $this->assertNotNull($usedRow->fresh());
        Storage::disk('payment_receipts')->assertMissing($unusedRow->image_path);
        Storage::disk('payment_receipts')->assertExists($usedRow->image_path);
    }

    public function test_receipt_page_does_not_expose_another_cashiers_payment_details(): void
    {
        $u = $this->user();
        $p = $this->product();
        $proof = $this->proof($u);
        $response = $this->postJson('/pos/checkout', $this->payload($p, $proof))->assertOk();
        $this->actingAs($this->user())->get($response->json('receipt_url'))->assertForbidden();
    }

    public function test_database_unique_reference_guard_rolls_back_when_precheck_misses_duplicate(): void
    {
        $user = $this->user();
        $product = $this->product();
        $first = $this->proof($user);
        $this->postJson('/pos/checkout', $this->payload($product, $first, 'gcash', '0123456789'))->assertOk();
        $repository = \Mockery::mock(PaymentReferenceRepository::class);
        $repository->shouldReceive('receiptUsing')->andReturn(null);
        $this->app->instance(PaymentReferenceRepository::class, $repository);
        $second = $this->proof($user);
        $this->postJson('/pos/checkout', $this->payload($product, $second, 'gcash', '0123456789'))->assertStatus(422);
        $this->assertSame(1, Sale::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame(19, $product->fresh()->p_quantity);
        $this->assertFalse(PaymentEvidence::find($second['id'])->payment()->exists());
    }

    public function test_other_payment_type_is_bound_to_the_uploaded_image(): void
    {
        $user = $this->user();
        $product = $this->product();
        $proof = $this->proof($user, 'other', 'PayPal');
        $payload = $this->payload($product, $proof, 'other');
        $payload['payments'][0]['other_type'] = 'Coins';
        $this->postJson('/pos/checkout', $payload)->assertStatus(422);
        $this->assertSame(0, Sale::count());
        $this->assertSame(20, $product->fresh()->p_quantity);
    }

    public function test_legacy_six_digit_reference_does_not_block_a_different_full_reference(): void
    {
        $user = $this->user();
        $product = $this->product();
        $sale = Sale::create(['receipt_no' => 'R-LEGACY', 'user_id' => $user->id, 'subtotal' => 100, 'total' => 100, 'status' => 'completed']);
        Payment::create(['sale_id' => $sale->id, 'm_payment' => 'gcash', 'amount' => 100, 'reference_no' => '123456']);
        $proof = $this->proof($user);
        $this->postJson('/pos/checkout', $this->payload($product, $proof, 'gcash', '123456'))->assertStatus(422);
        $this->postJson('/pos/checkout', $this->payload($product, $proof, 'gcash', '999999123456'))->assertOk();
        $this->assertSame(2, Sale::count());
    }
}
