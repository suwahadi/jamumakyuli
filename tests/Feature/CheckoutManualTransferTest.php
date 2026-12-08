<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Models\Product;
use App\Services\CartService;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class CheckoutManualTransferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake();
        config([
            'services.midtrans.server_key' => 'test-server-key',
            'services.midtrans.client_key' => 'test-client-key',
            'services.midtrans.is_production' => false,
        ]);

        $product = Product::factory()->create(['original_price' => 100000, 'promo_price' => null, 'stock' => 5, 'is_active' => true]);
        app(CartService::class)->add($product->id, 1);
    }

    private function fillCheckout(): Testable
    {
        return Livewire::test('pages::storefront.checkout')
            ->set('customer_name', 'Siti')->set('customer_email', 'siti@test.local')->set('customer_phone', '081234567890')
            ->set('shipping_address', 'Jl. Melati 1')
            ->set('provinceId', 10)->set('cityId', 138)->set('districtId', 1348)->set('subDistrictId', 17641)
            ->set('courier', 'jne')
            ->call('selectShipping', 0);
    }

    public function test_checkout_creates_transfer_order_without_calling_midtrans(): void
    {
        $this->configureBankAccount();

        $component = $this->fillCheckout()->call('placeOrder');

        $order = Order::query()->sole();
        $component->assertRedirect(route('checkout.success', $order->uuid));

        $this->assertSame(OrderStatus::PENDING, $order->status);
        $this->assertSame(PaymentMethod::TRANSFER, $order->payment_method);
        $this->assertGreaterThanOrEqual(1, $order->unique_code);
        $this->assertLessThanOrEqual(999, $order->unique_code);
        $this->assertSame($order->subtotal + $order->shipping_cost + $order->unique_code, $order->grand_total);
        Http::assertNothingSent();
    }

    public function test_checkout_without_unique_code_keeps_plain_total(): void
    {
        $this->configureBankAccount();
        SettingService::set('unique_code_enabled', '0');

        $this->fillCheckout()->call('placeOrder');

        $order = Order::query()->sole();
        $this->assertSame(0, $order->unique_code);
        $this->assertSame($order->subtotal + $order->shipping_cost, $order->grand_total);
    }

    public function test_checkout_blocked_without_bank_accounts(): void
    {
        $this->fillCheckout()
            ->assertSee('Pembayaran transfer belum tersedia. Hubungi kami via WhatsApp.')
            ->call('placeOrder');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_checkout_summary_shows_transfer_method(): void
    {
        $this->configureBankAccount();

        Livewire::test('pages::storefront.checkout')
            ->assertSee('Transfer Bank')
            ->assertSee('Kode unik ditambahkan pada total transfer.');

        SettingService::set('unique_code_enabled', '0');

        Livewire::test('pages::storefront.checkout')
            ->assertSee('Transfer Bank')
            ->assertDontSee('Kode unik ditambahkan pada total transfer.');
    }
}
