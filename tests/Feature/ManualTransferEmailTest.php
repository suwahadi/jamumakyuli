<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Services\BrevoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManualTransferEmailTest extends TestCase
{
    use RefreshDatabase;

    private function newOrderEmail(Order $order): string
    {
        return app(BrevoService::class)->buildNewOrderCustomerPayload($order)['htmlContent'];
    }

    public function test_new_order_email_lists_bank_accounts_and_upload_button(): void
    {
        $this->configureBankAccount('BCA', '1234567890', 'Yuli');
        $order = Order::factory()->transfer()->create(['unique_code' => 137, 'grand_total' => 250137]);

        $html = $this->newOrderEmail($order);

        $this->assertStringContainsString('1234567890', $html);
        $this->assertStringContainsString('a.n. Yuli', $html);
        $this->assertStringContainsString('Unggah Bukti Transfer', $html);
        $this->assertStringContainsString(rupiah($order->grand_total), $html);
        $this->assertStringContainsString('Termasuk kode unik 137', $html);
        $this->assertStringContainsString('Transfer sebelum', $html);
        $this->assertStringContainsString(e(route('checkout.success', $order)), $html);
        $this->assertStringNotContainsString('Bayar Sekarang', $html);
    }

    public function test_midtrans_order_email_keeps_pay_button(): void
    {
        config(['storefront.payment.midtrans' => true]);
        $this->configureBankAccount('BCA', '1234567890', 'Yuli');
        $order = Order::factory()->create(['payment_method' => PaymentMethod::MIDTRANS]);

        $html = $this->newOrderEmail($order);

        $this->assertStringContainsString('Bayar Sekarang', $html);
        $this->assertStringNotContainsString('Unggah Bukti Transfer', $html);
    }

    public function test_order_summary_shows_unique_code_line(): void
    {
        $withCode = Order::factory()->transfer()->create(['unique_code' => 137, 'grand_total' => 250137]);
        $withoutCode = Order::factory()->transfer()->create(['unique_code' => 0]);

        $html = $this->newOrderEmail($withCode);
        $this->assertStringContainsString('Kode Unik', $html);
        $this->assertStringContainsString('137', $html);

        $this->assertStringNotContainsString('Kode Unik', $this->newOrderEmail($withoutCode));
    }

    public function test_invoice_shows_unique_code_and_transfer_method(): void
    {
        $order = Order::factory()->transfer()->create(['unique_code' => 137, 'grand_total' => 250137]);

        $this->get(route('orders.invoice', $order))
            ->assertOk()
            ->assertSee('Kode Unik')
            ->assertSee('Transfer Bank');
    }

    public function test_order_page_summary_shows_unique_code_line(): void
    {
        $this->configureBankAccount();
        $order = Order::factory()->transfer()->create(['unique_code' => 137, 'grand_total' => 250137]);

        $this->get(route('checkout.success', $order))
            ->assertOk()
            ->assertSee('Kode Unik');
    }
}
