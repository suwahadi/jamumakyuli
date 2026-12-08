<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Jobs\SendBrevoEmail;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class AdminManualTransferTest extends TestCase
{
    use RefreshDatabase;

    private const ORDER_PAGE = 'pages::admin.orders.show';

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_sees_proof_card_and_actions(): void
    {
        $order = Order::factory()->awaitingVerification()->create(['unique_code' => 137, 'grand_total' => 250137]);

        $this->actingAs($this->admin())
            ->get(route('admin.orders.show', $order->order_number))
            ->assertOk()
            ->assertSee('Bukti Transfer')
            ->assertSee(route('admin.orders.payment-proof', $order->order_number), false)
            ->assertSee('Kode unik 137')
            ->assertSee('Rp 250.137')
            ->assertSee('Tandai Lunas')
            ->assertSee('Batalkan Pesanan')
            ->assertDontSee('type="file"', false);
    }

    public function test_proof_card_hidden_without_proof(): void
    {
        $order = Order::factory()->transfer()->create();

        $this->actingAs($this->admin())
            ->get(route('admin.orders.show', $order->order_number))
            ->assertOk()
            ->assertDontSee(route('admin.orders.payment-proof', $order->order_number), false);
    }

    public function test_admin_marks_awaiting_order_paid(): void
    {
        $order = Order::factory()->awaitingVerification()->create();

        Livewire::actingAs($this->admin())
            ->test(self::ORDER_PAGE, ['order' => $order])
            ->call('markPaid');

        $order->refresh();
        $this->assertSame(OrderStatus::PAID, $order->status);
        $this->assertNotNull($order->paid_at);
        Queue::assertPushed(SendBrevoEmail::class, fn (SendBrevoEmail $job): bool => $job->event === 'payment_paid');
    }

    public function test_stale_mark_paid_does_not_revive_cancelled_order(): void
    {
        $product = Product::factory()->inStock(5)->create();
        $order = Order::factory()->transfer()->create();
        $order->items()->create(['product_id' => $product->id, 'variant_id' => null, 'price' => 10000, 'quantity' => 2, 'total' => 20000]);

        $page = Livewire::actingAs($this->admin())->test(self::ORDER_PAGE, ['order' => $order]);

        app(OrderService::class)->cancel($order->fresh(), 'Sistem', onlyUnpaid: true);

        $page->call('markPaid')->assertDispatched('toast-show');

        $order->refresh();
        $this->assertSame(OrderStatus::CANCELLED, $order->status);
        $this->assertNull($order->paid_at);
        $this->assertSame(7, $product->fresh()->stock);
        Queue::assertNotPushed(SendBrevoEmail::class, fn (SendBrevoEmail $job): bool => $job->event === 'payment_paid');
    }

    public function test_mark_paid_keeps_shipped_order_shipped(): void
    {
        $order = Order::factory()->transfer()->create(['status' => OrderStatus::SHIPPED, 'paid_at' => now()->subDay()]);

        app(OrderService::class)->markAsPaid($order, 'Admin');

        $this->assertSame(OrderStatus::SHIPPED, $order->fresh()->status);
    }

    public function test_admin_cancels_awaiting_order_and_restores_stock(): void
    {
        $product = Product::factory()->inStock(5)->create();
        $order = Order::factory()->awaitingVerification()->create();
        $order->items()->create(['product_id' => $product->id, 'variant_id' => null, 'price' => 10000, 'quantity' => 2, 'total' => 20000]);

        Livewire::actingAs($this->admin())
            ->test(self::ORDER_PAGE, ['order' => $order])
            ->call('cancelOrder');

        $this->assertSame(OrderStatus::CANCELLED, $order->fresh()->status);
        $this->assertSame(7, $product->fresh()->stock);
    }

    public function test_auto_cancel_skips_awaiting_verification(): void
    {
        Setting::query()->updateOrCreate(['key' => 'expiry_order'], ['value' => '1440']);
        cache()->flush();
        $order = Order::factory()->awaitingVerification()->create();
        $order->forceFill(['created_at' => now()->subDays(3)])->save();

        $this->artisan('orders:cancel-unpaid');

        $this->assertSame(OrderStatus::AWAITING_VERIFICATION, $order->fresh()->status);
    }

    public function test_order_list_shows_awaiting_summary(): void
    {
        Order::factory()->awaitingVerification()->count(3)->create();
        Order::factory()->transfer()->create();

        Livewire::actingAs($this->admin())
            ->test('pages::admin.orders.index')
            ->assertSee('Menunggu Verifikasi')
            ->assertSet('awaitingVerificationCount', 3);
    }

    public function test_reconcile_ignores_transfer_orders(): void
    {
        config(['storefront.payment.midtrans' => true]);
        Http::fake();
        $order = Order::factory()->transfer()->create();
        $order->forceFill(['created_at' => now()->subHour()])->save();

        $this->artisan('payments:midtrans:reconcile')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
    }
}
