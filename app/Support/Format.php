<?php

namespace App\Support;

/**
 * Arvude vormindamine eesti moodi: koma kümnendkohtades, tühik tuhandetes.
 */
class Format
{
    public static function number(float|int|string|null $value, int $decimals = 2): string
    {
        if ($value === null || $value === '') {
            return '–';
        }

        return number_format((float) $value, $decimals, ',', ' ');
    }

    public static function eur(float|int|string|null $value, int $decimals = 2): string
    {
        if ($value === null || $value === '') {
            return '–';
        }

        return self::number($value, $decimals).' €';
    }
}
