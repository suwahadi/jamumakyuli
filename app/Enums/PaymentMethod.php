<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentMethod: string
{
    case TRANSFER = 'transfer';
    case MIDTRANS = 'midtrans';

    public function label(): string
    {
        return match ($this) {
            self::TRANSFER => 'Transfer Bank',
            self::MIDTRANS => 'Midtrans',
        };
    }
}
