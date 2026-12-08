<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\BusinessRuleException;
use App\Models\Order;
use App\Services\OrderActivityService;
use App\Support\ImageWebp;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class PaymentProofService
{
    private const DISK = 'local';

    private const FOLDER = 'payment-proofs';

    private const MAX_SIDE = 2000;

    private const QUALITY = 80;

    public function __construct(
        private readonly OrderActivityService $activities,
    ) {}

    public function store(Order $order, UploadedFile $file): Order
    {
        try {
            $path = ImageWebp::store($file, self::FOLDER, self::MAX_SIDE, self::QUALITY, self::DISK);
        } catch (RuntimeException) {
            throw ValidationException::withMessages(['proof' => 'File tidak dikenali sebagai gambar yang aman.'])
                ->errorBag('paymentProof');
        }

        try {
            $previous = DB::transaction(function () use ($order, $path): ?string {
                $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                if (! $locked->acceptsPaymentProof()) {
                    throw new BusinessRuleException('Bukti transfer tidak bisa diunggah untuk pesanan ini.');
                }

                $previous = $locked->payment_proof_path;

                $locked->update([
                    'payment_proof_path' => $path,
                    'payment_proof_uploaded_at' => now(),
                    'payment_method' => PaymentMethod::TRANSFER,
                    'status' => OrderStatus::AWAITING_VERIFICATION,
                ]);

                return $previous;
            });
        } catch (Throwable $e) {
            ImageWebp::delete($path, self::DISK);

            throw $e;
        }

        if ($previous !== null && $previous !== $path) {
            ImageWebp::delete($previous, self::DISK);
        }

        $order->refresh();

        $this->activities->paymentProofUploaded($order, replaced: $previous !== null);

        return $order;
    }
}
