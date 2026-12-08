<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderActivityType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesProofFiles;
use Tests\TestCase;

class PaymentProofUploadTest extends TestCase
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

    private function upload(Order $order, UploadedFile $file): TestResponse
    {
        return $this->from(route('checkout.success', $order))
            ->post(route('orders.payment-proof.store', $order), ['proof' => $file]);
    }

    private function storedProofs(): array
    {
        return Storage::disk('local')->allFiles('payment-proofs');
    }

    public function test_customer_uploads_jpeg_proof(): void
    {
        $order = Order::factory()->transfer()->create();

        $this->upload($order, $this->realJpeg())
            ->assertRedirect(route('checkout.success', $order))
            ->assertSessionHas('payment_proof_uploaded', true)
            ->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(OrderStatus::AWAITING_VERIFICATION, $order->status);
        $this->assertSame(PaymentMethod::TRANSFER, $order->payment_method);
        $this->assertNotNull($order->payment_proof_uploaded_at);
        $this->assertStringStartsWith('payment-proofs/', $order->payment_proof_path);
        $this->assertStringEndsWith('.webp', $order->payment_proof_path);
        Storage::disk('local')->assertExists($order->payment_proof_path);

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer(Storage::disk('local')->get($order->payment_proof_path));
        $this->assertSame('image/webp', $mime);

        $activity = $order->activities()->get()->last();
        $this->assertSame(OrderActivityType::PAYMENT_PROOF_UPLOADED, $activity->type);
        $this->assertSame('Bukti transfer diunggah.', $activity->description);
        $this->assertSame($order->customer_name, $activity->actor);
    }

    public function test_accepts_png_and_webp(): void
    {
        $pngOrder = Order::factory()->transfer()->create();
        $webpOrder = Order::factory()->transfer()->create();

        $this->upload($pngOrder, $this->realPng())->assertSessionHasNoErrors();
        $this->upload($webpOrder, $this->realWebp())->assertSessionHasNoErrors();

        $this->assertSame(OrderStatus::AWAITING_VERIFICATION, $pngOrder->fresh()->status);
        $this->assertSame(OrderStatus::AWAITING_VERIFICATION, $webpOrder->fresh()->status);
    }

    public function test_replacing_proof_deletes_old_file(): void
    {
        $order = Order::factory()->transfer()->create();

        $this->upload($order, $this->realJpeg());
        $first = $order->fresh()->payment_proof_path;

        $this->upload($order, $this->realPng());
        $order->refresh();

        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($order->payment_proof_path);
        $this->assertCount(1, $this->storedProofs());
        $this->assertSame(OrderStatus::AWAITING_VERIFICATION, $order->status);
        $this->assertSame('Bukti transfer diganti.', $order->activities()->get()->last()->description);
    }

    public function test_legacy_pending_order_becomes_transfer_on_upload(): void
    {
        $order = Order::factory()->create(['payment_method' => null]);

        $this->upload($order, $this->realJpeg())->assertSessionHasNoErrors();

        $this->assertSame(PaymentMethod::TRANSFER, $order->fresh()->payment_method);
    }

    public function test_rejects_upload_for_closed_orders(): void
    {
        $paid = Order::factory()->transfer()->paid()->create();
        $cancelled = Order::factory()->transfer()->create(['status' => OrderStatus::CANCELLED]);

        foreach ([$paid, $cancelled] as $order) {
            $status = $order->status;

            $this->upload($order, $this->realJpeg())
                ->assertRedirect(route('checkout.success', $order))
                ->assertSessionHasErrorsIn('paymentProof', ['proof' => 'Bukti transfer tidak bisa diunggah untuk pesanan ini.']);

            $this->assertSame($status, $order->fresh()->status);
            $this->assertNull($order->fresh()->payment_proof_path);
        }

        $this->assertSame([], $this->storedProofs());
    }

    public function test_rejects_dangerous_file_over_http(): void
    {
        $order = Order::factory()->transfer()->create();

        $this->upload($order, $this->fileWithBytes('bukti.jpg', '<?php system($_GET[1]); ?>'))
            ->assertSessionHasErrorsIn('paymentProof', ['proof']);

        $this->assertSame([], $this->storedProofs());
        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
    }

    public function test_upload_is_throttled(): void
    {
        $order = Order::factory()->transfer()->create();

        foreach (range(1, 5) as $ignored) {
            $this->upload($order, $this->fileWithBytes('a.pdf', '%PDF-1.4'))->assertRedirect();
        }

        $this->upload($order, $this->fileWithBytes('a.pdf', '%PDF-1.4'))->assertStatus(429);
    }

    public function test_stored_proof_is_downscaled(): void
    {
        $order = Order::factory()->transfer()->create();

        $this->upload($order, $this->realJpeg(4000, 3000))->assertSessionHasNoErrors();

        [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($order->fresh()->payment_proof_path));
        $this->assertSame(2000, $width);
        $this->assertSame(1500, $height);
    }

    public function test_jpeg_exif_orientation_is_applied(): void
    {
        $order = Order::factory()->transfer()->create();

        $this->upload($order, $this->jpegWithExifOrientation(200, 100, 6))->assertSessionHasNoErrors();

        [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($order->fresh()->payment_proof_path));
        $this->assertSame(100, $width);
        $this->assertSame(200, $height);
    }
}
