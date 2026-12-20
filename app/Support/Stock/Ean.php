<?php

namespace App\Support\Stock;

/**
 * Toote triipkood. EAN-8, EAN-13, UPC-A ja GTIN-14 kontrollitakse kontrollnumbriga,
 * UPC-A (12 numbrit) hoitakse EAN-13 kujul (ees 0). Muud tootja koodid (Code 128,
 * nt Inslogicu 15-kohaline number) võetakse vastu sellisena, nagu need on.
 */
final class Ean
{
    /** GTIN-i pikkused, millel on kontrollnumber. */
    private const GTIN_LENGTHS = [8, 13, 14];

    /** Puhastab koodi ja kontrollib seda. Vigase koodi puhul null. */
    public static function normalize(?string $code): ?string
    {
        $raw = strtoupper((string) preg_replace('/\s+/u', '', trim((string) $code)));

        if ($raw === '') {
            return null;
        }

        if (ctype_digit($raw)) {
            if (strlen($raw) === 12) {
                $raw = '0'.$raw;
            }

            if (in_array(strlen($raw), self::GTIN_LENGTHS, true)) {
                return self::checkDigit(substr($raw, 0, -1)) === (int) substr($raw, -1) ? $raw : null;
            }

            // Pikem numbrikood (Code 128); lühem või 9–11 numbrit on tõenäoliselt valesti loetud EAN
            return strlen($raw) >= 15 && strlen($raw) <= 32 ? $raw : null;
        }

        // Tähtedega tootja kood, vähemalt üks täht ja üks number
        return preg_match('/^(?=.*[A-Z])(?=.*\d)[A-Z0-9][A-Z0-9\-.\/]{5,31}$/', $raw) ? $raw : null;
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
