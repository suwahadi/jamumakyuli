<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Services\OrderService;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MidtransSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config([
            'services.midtrans.server_key' => 'test-server-key',
            'services.midtrans.client_key' => 'test-client-key',
            'services.midtrans.is_production' => false,
        ]);
    }

    private function reconcileEvent(): Event
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, 'payments:midtrans:reconcile'));

        $this->assertNotNull($event, 'Jadwal rekonsiliasi Midtrans harus tetap terdaftar.');

        return $event;
    }

    public function test_midtrans_is_disabled_by_default(): void
    {
        $this->assertFalse(midtrans_enabled());
    }

    public function test_midtrans_routes_return_404_when_disabled(): void
    {
        $this->postJson(route('payments.midtrans.notification'), [])->assertNotFound();
        $this->get(route('payments.midtrans.finish'))->assertNotFound();
    }

    public function test_midtrans_routes_respond_when_enabled(): void
    {
        config(['storefront.payment.midtrans' => true]);

        $this->assertNotSame(404, $this->postJson(route('payments.midtrans.notification'), [])->status());
    }

    public function test_reconcile_runs_only_when_enabled(): void
    {
        $event = $this->reconcileEvent();

        $this->assertFalse($event->filtersPass(app()));

        config(['storefront.payment.midtrans' => true]);

        $this->assertTrue($event->filtersPass(app()));
    }

    public function test_cancel_does_not_call_midtrans_when_disabled(): void
    {
        Http::fake();

        $order = Order::factory()->create(['status' => OrderStatus::PENDING]);
        PaymentAttempt::factory()->create(['order_id' => $order->id]);

        app(OrderService::class)->cancel($order);

        Http::assertNothingSent();
        $this->assertSame(OrderStatus::CANCELLED, $order->fresh()->status);
    }
}
