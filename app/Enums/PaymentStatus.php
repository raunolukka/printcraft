<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'ootab';
    case Prepaid = 'ettemaks';
    case Paid = 'makstud';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Ootab makset',
            self::Prepaid => 'Ettemaks laekunud',
            self::Paid => 'Makstud',
        };
    }
}
