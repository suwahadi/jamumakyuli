<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;

final class UniqueCodeGenerator
{
    public function __construct(
        private readonly ManualTransferSettings $settings,
    ) {}

    public function generate(): int
    {
        if (midtrans_enabled() || ! $this->settings->uniqueCodeEnabled()) {
            return 0;
        }

        $range = range($this->settings->uniqueCodeMin(), $this->settings->uniqueCodeMax());

        $taken = Order::query()
            ->where('payment_method', PaymentMethod::TRANSFER->value)
            ->whereIn('status', [OrderStatus::PENDING->value, OrderStatus::AWAITING_VERIFICATION->value])
            ->where('unique_code', '>', 0)
            ->pluck('unique_code')
            ->map(fn (mixed $code): int => (int) $code)
            ->all();

        $available = array_values(array_diff($range, $taken));

        $pool = $available === [] ? $range : $available;

        return $pool[random_int(0, count($pool) - 1)];
    }
}
