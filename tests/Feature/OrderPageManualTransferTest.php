<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\MakesProofFiles;
use Tests\TestCase;

class OrderPageManualTransferTest extends TestCase
{
    use MakesProofFiles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Queue::fake();
        Storage::fake('local');
    }

    private function transferOrder(): Order
    {
        return Order::factory()->transfer()->create([
            'subtotal' => 235000,
            'shipping_cost' => 15000,
            'unique_code' => 137,
            'grand_total' => 250137,
        ]);
    }

    public function test_pending_transfer_order_shows_amount_accounts_and_form(): void
    {
        $this->configureBankAccount('BCA', '1234567890', 'Yuli');
        $order = $this->transferOrder();

        $this->get(route('checkout.success', $order))
            ->assertOk()
            ->assertSee('Rp 250.137')
            ->assertSee('kode unik 137')
            ->assertSee('1234567890')
            ->assertSee('a.n. Yuli')
            ->assertSee('Bayar sebelum')
            ->assertSee(route('orders.payment-proof.store', $order), false)
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertDontSee('Bayar Sekarang')
            ->assertDontSee('wire:poll', false);

        Http::assertNothingSent();
    }

    public function test_awaiting_verification_shows_proof_and_replace_button(): void
    {
        $this->configureBankAccount('BCA', '1234567890', 'Yuli');
        $order = Order::factory()->awaitingVerification()->create();

        $this->get(route('checkout.success', $order))
            ->assertOk()
            ->assertSee('Bukti transfer sudah kami terima dan sedang dicek admin.')
            ->assertSee(route('orders.payment-proof.show', $order), false)
            ->assertSee('Ganti Bukti');
    }

    public function test_transfer_order_stays_transfer_when_midtrans_enabled(): void
    {
        config(['storefront.payment.midtrans' => true]);
        $this->configureBankAccount('BCA', '1234567890', 'Yuli');
        $order = $this->transferOrder();

        $this->get(route('checkout.success', $order))
            ->assertOk()
            ->assertSee('1234567890')
            ->assertSee('name="proof"', false)
            ->assertDontSee('Bayar Sekarang');

        Http::assertNothingSent();
    }

    public function test_validation_error_is_shown_inline(): void
    {
        $this->configureBankAccount('BCA', '1234567890', 'Yuli');
        $order = $this->transferOrder();

        $this->from(route('checkout.success', $order))
            ->followingRedirects()
            ->post(route('orders.payment-proof.store', $order), ['proof' => $this->fileWithBytes('a.pdf', '%PDF-1.4')])
            ->assertOk()
            ->assertSee('Unggah gambar JPG, PNG, atau WebP maksimal 5 MB.');
    }

    public function test_rejection_on_closed_order_is_visible(): void
    {
        $this->configureBankAccount('BCA', '1234567890', 'Yuli');
        $cancelled = Order::factory()->transfer()->create(['status' => OrderStatus::CANCELLED]);
        $paid = Order::factory()->transfer()->paid()->create();

        $this->from(route('checkout.success', $cancelled))
            ->followingRedirects()
            ->post(route('orders.payment-proof.store', $cancelled), ['proof' => $this->realJpeg()])
            ->assertOk()
            ->assertSee('id="proof-error"', false)
            ->assertSee('Bukti transfer tidak bisa diunggah untuk pesanan ini.')
            ->assertSee('Jika Anda sudah transfer, hubungi kami via WhatsApp.');

        $this->from(route('checkout.success', $paid))
            ->followingRedirects()
            ->post(route('orders.payment-proof.store', $paid), ['proof' => $this->realJpeg()])
            ->assertOk()
            ->assertSee('id="proof-error"', false);
    }

    public function test_success_flash_triggers_toast(): void
    {
        $this->configureBankAccount('BCA', '1234567890', 'Yuli');
        $order = Order::factory()->awaitingVerification()->create();

        session()->flash('payment_proof_uploaded', true);

        Livewire::test('pages::storefront.order-success', ['order' => $order])
            ->assertDispatched('toast-show');
    }

    public function test_pending_order_without_accounts_shows_whatsapp_notice(): void
    {
        $order = $this->transferOrder();

        $this->get(route('checkout.success', $order))
            ->assertOk()
            ->assertSee('Rekening tujuan belum tersedia. Hubungi kami via WhatsApp.')
            ->assertDontSee('name="proof"', false);
    }

    public function test_dashboard_shows_verification_notice(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->awaitingVerification()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->get(route('dashboard.orders.show', $order->order_number))
            ->assertOk()
            ->assertSee('Bukti transfer sedang dicek admin.');
    }
}
