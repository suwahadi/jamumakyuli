<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesProofFiles;
use Tests\TestCase;

class PaymentProofServeTest extends TestCase
{
    use MakesProofFiles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Queue::fake();
        $this->configureBankAccount();
    }

    private function orderWithProof(): Order
    {
        $order = Order::factory()->transfer()->create();

        $this->post(route('orders.payment-proof.store', $order), ['proof' => $this->realJpeg()])
            ->assertSessionHasNoErrors();

        return $order->fresh();
    }

    public function test_proof_is_served_with_safe_headers(): void
    {
        $order = $this->orderWithProof();

        $response = $this->get(route('orders.payment-proof.show', $order))->assertOk();

        $this->assertSame('image/webp', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame("default-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringStartsWith('inline', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_returns_404_without_proof(): void
    {
        $order = Order::factory()->transfer()->create();

        $this->get(route('orders.payment-proof.show', $order))->assertNotFound();
    }

    public function test_returns_404_when_file_is_missing(): void
    {
        $order = Order::factory()->awaitingVerification()->create();

        $this->get(route('orders.payment-proof.show', $order))->assertNotFound();
    }

    public function test_admin_route_requires_admin(): void
    {
        $order = $this->orderWithProof();
        $url = route('admin.orders.payment-proof', $order->order_number);

        $this->get($url)->assertRedirect(route('login'));

        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $this->actingAs($customer)->get($url)->assertForbidden();

        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)->get($url)->assertOk();
        $this->assertSame('image/webp', $response->headers->get('Content-Type'));
    }
}
