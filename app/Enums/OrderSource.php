<?php

namespace App\Enums;

enum OrderSource: string
{
    case Email = 'email';
    case Facebook = 'facebook';
    case Website = 'koduleht';
    case Phone = 'telefon';
    case Other = 'muu';

    public function label(): string
    {
        return match ($this) {
            self::Email => 'E-post',
            self::Facebook => 'Facebook',
            self::Website => 'Koduleht',
            self::Phone => 'Telefon',
            self::Other => 'Muu',
        };
    }
}
