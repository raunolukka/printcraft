<?php

namespace App\Support\Stock;

/**
 * Tootekood (EAN-8, EAN-13, UPC-A, GTIN-14). UPC-A (12 numbrit) hoitakse EAN-13 kujul: ees 0.
 */
final class Ean
{
    /** Puhastab koodi ja kontrollib kontrollnumbrit. Vigase koodi puhul null. */
    public static function normalize(?string $code): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $code);

        if (strlen($digits) === 12) {
            $digits = '0'.$digits;
        }

        if (! in_array(strlen($digits), [8, 13, 14], true)) {
            return null;
        }

        return self::checkDigit(substr($digits, 0, -1)) === (int) substr($digits, -1) ? $digits : null;
    }

    /** GTIN kontrollnumber: paremalt vasakule kaal 3, 1, 3, 1 … */
    public static function checkDigit(string $body): int
    {
        $sum = 0;
        foreach (array_reverse(str_split($body)) as $i => $digit) {
            $sum += (int) $digit * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10;
    }
}
