<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\Order;
use Illuminate\Notifications\Notification;

final class PaymentProofUploadedNotification extends Notification
{
    public function __construct(public readonly Order $order) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => NotificationType::PAYMENT_PROOF->value,
            'order_number' => $this->order->order_number,
            'title' => 'Bukti transfer masuk',
            'message' => 'Pesanan '.$this->order->order_number.' menunggu verifikasi pembayaran.',
        ];
    }
}
