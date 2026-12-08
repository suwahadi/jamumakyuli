<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SendBrevoEmail;
use App\Models\Order;
use App\Models\User;
use App\Services\BrevoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesProofFiles;
use Tests\TestCase;

class PaymentProofNotificationTest extends TestCase
{
    use MakesProofFiles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Queue::fake();
        $this->configureBankAccount();
        config(['services.brevo.admin_email' => 'admin@jamumakyuli.test']);
    }

    private function uploadProof(Order $order): void
    {
        $this->post(route('orders.payment-proof.store', $order), ['proof' => $this->realJpeg()])
            ->assertSessionHasNoErrors();
    }

    public function test_upload_dispatches_admin_email(): void
    {
        $order = Order::factory()->transfer()->create();

        $this->uploadProof($order);

        Queue::assertPushed(SendBrevoEmail::class, fn (SendBrevoEmail $job): bool => $job->event === 'payment_proof_uploaded'
            && $job->order->is($order));
    }

    public function test_upload_notifies_admins_only(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();
        $order = Order::factory()->transfer()->create(['user_id' => $customer->id]);

        $this->uploadProof($order);

        $this->assertSame(1, $admin->notifications()->count());
        $data = $admin->notifications()->first()->data;
        $this->assertSame('payment_proof', $data['type']);
        $this->assertSame($order->order_number, $data['order_number']);
        $this->assertSame('Bukti transfer masuk', $data['title']);
        $this->assertSame('Pesanan '.$order->order_number.' menunggu verifikasi pembayaran.', $data['message']);
        $this->assertSame(0, $customer->notifications()->count());
    }

    public function test_admin_email_payload(): void
    {
        $order = Order::factory()->awaitingVerification()->create([
            'customer_name' => 'Siti Aminah',
            'grand_total' => 250137,
            'unique_code' => 137,
        ]);

        $payload = app(BrevoService::class)->buildPaymentProofAdminPayload($order);

        $this->assertSame('admin@jamumakyuli.test', $payload['to'][0]['email']);
        $this->assertSame('[Bukti Transfer] #'.$order->order_number.', Siti Aminah', $payload['subject']);
        $this->assertStringContainsString($order->order_number, $payload['htmlContent']);
        $this->assertStringContainsString('Rp 250.137', $payload['htmlContent']);
        $this->assertStringContainsString('Termasuk kode unik 137', $payload['htmlContent']);
        $this->assertStringContainsString(e(route('admin.orders.show', $order->order_number)), $payload['htmlContent']);
        $this->assertStringContainsString('MENUNGGU VERIFIKASI', $payload['htmlContent']);
    }

    public function test_admin_email_without_unique_code_has_no_note(): void
    {
        $order = Order::factory()->awaitingVerification()->create(['unique_code' => 0]);

        $payload = app(BrevoService::class)->buildPaymentProofAdminPayload($order);

        $this->assertStringNotContainsString('Termasuk kode unik', $payload['htmlContent']);
    }

    public function test_send_job_sends_payment_proof_email(): void
    {
        config(['services.brevo.key' => 'test-key']);
        Http::fake(['*/smtp/email' => Http::response(['messageId' => 'x'], 201)]);
        $order = Order::factory()->awaitingVerification()->create();

        (new SendBrevoEmail($order, 'payment_proof_uploaded'))->handle(app(BrevoService::class));

        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => str_contains((string) $request['subject'], '[Bukti Transfer]'));
    }

    public function test_email_preview_lists_payment_proof_template(): void
    {
        Order::factory()->awaitingVerification()->create();

        $this->get(route('email.preview'))->assertOk()->assertSee('payment-proof-admin');
        $this->get(route('email.preview', 'payment-proof-admin'))->assertOk()->assertSee('Bukti transfer masuk');
    }
}
