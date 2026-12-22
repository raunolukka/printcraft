<?php

namespace App\Support;

/**
 * Seinatähtede abi: tähesuuruse valik ja tähtede loendamine samamoodi nagu
 * brauseris (resources/js/wall-letters), et hind klapiks.
 */
class WallLetters
{
    public const CASE_MODES = [
        'asis' => 'Nagu kirjutatud',
        'upper' => 'KÕIK SUURED',
        'lower' => 'kõik väikesed',
        'first' => 'Esimene täht suur',
        'title' => 'Iga Sõna Suurega',
    ];

    public static function applyCase(string $text, string $mode): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return match ($mode) {
            'upper' => mb_strtoupper($text),
            'lower' => mb_strtolower($text),
            'first' => mb_strtoupper(mb_substr(mb_strtolower($text), 0, 1)).mb_substr(mb_strtolower($text), 1),
            'title' => (string) preg_replace_callback('/(^|\s)(\S)/u', fn ($m) => $m[1].mb_strtoupper($m[2]), mb_strtolower($text)),
            default => $text,
        };
    }

    /** Tähed, numbrid ja märgid; tühikud tasuta. */
    public static function letterCount(string $text): int
    {
        return mb_strlen((string) preg_replace('/\s+/u', '', $text));
    }

    /** Kliendi hind tähe kohta: käibemaksuga, kui see on seadetes (Printcraft praegu km-kohustuslane ei ole). */
    public static function grossPrice(float $net): float
    {
        $vat = (float) config('printcraft.wall_letters.vat_rate', 0);

        return round($net * (1 + $vat / 100), 2);
    }
}
