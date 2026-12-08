<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderActivityType: string
{
    case CREATED = 'dibuat';
    case PAYMENT_STARTED = 'pembayaran_dimulai';
    case PAYMENT_PROOF_UPLOADED = 'bukti_transfer';
    case PAID = 'lunas';
    case SHIPPED = 'dikirim';
    case DELIVERED = 'selesai';
    case CANCELLED = 'dibatalkan';
    case PAYMENT_FAILED = 'pembayaran_gagal';

    public function label(): string
    {
        return match ($this) {
            self::CREATED => 'Pesanan Dibuat',
            self::PAYMENT_STARTED => 'Pembayaran Dimulai',
            self::PAYMENT_PROOF_UPLOADED => 'Bukti Transfer Diunggah',
            self::PAID => 'Pembayaran Diterima',
            self::SHIPPED => 'Pesanan Dikirim',
            self::DELIVERED => 'Pesanan Diterima',
            self::CANCELLED => 'Pesanan Dibatalkan',
            self::PAYMENT_FAILED => 'Pembayaran Gagal',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::CREATED => 'slate',
            self::PAYMENT_STARTED => 'amber',
            self::PAYMENT_PROOF_UPLOADED => 'indigo',
            self::PAID => 'emerald',
            self::SHIPPED => 'sky',
            self::DELIVERED => 'teal',
            self::CANCELLED => 'rose',
            self::PAYMENT_FAILED => 'rose',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::CREATED => 'shopping-bag',
            self::PAYMENT_STARTED => 'credit-card',
            self::PAYMENT_PROOF_UPLOADED => 'arrow-up-tray',
            self::PAID => 'check-circle',
            self::SHIPPED => 'truck',
            self::DELIVERED => 'check-badge',
            self::CANCELLED => 'x-circle',
            self::PAYMENT_FAILED => 'exclamation-triangle',
        };
    }
}
