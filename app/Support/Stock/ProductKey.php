<?php

namespace App\Support\Stock;

/**
 * Toote tunnus topelttoodete leidmiseks: tootja + materjal + värv + rulli kaal,
 * kirjapildist sõltumata. „Bambu“ = „Bambu Lab“, „PLA pure“ = „PLA Pure“,
 * „Matte PLA“ = „PLA Matte“, „PETG Basic“ = „PETG“, „must“ = „Black“,
 * värvi „Pure White“ materjalil „PLA Pure“ = „White“.
 */
final class ProductKey
{
    /** Sõnad, mis toote tunnust ei muuda. */
    private const BRAND_NOISE = ['lab', 'labs', 'filament', 'filaments', '3d'];

    private const TYPE_NOISE = ['basic'];

    public static function of(?string $brand, ?string $type, ?string $color, ?int $grams): ?string
    {
        $brandTokens = array_values(array_diff(self::tokens($brand), self::BRAND_NOISE));
        $typeTokens = array_values(array_unique(array_diff(self::tokens($type), self::TYPE_NOISE)));

        if ($brandTokens === [] || $typeTokens === []) {
            return null;
        }

        sort($typeTokens);

        // Värvinimes korduv materjali sõna (nt „Pure White“ materjalil „PLA Pure“) ei loe
        $colorTokens = array_values(array_unique(array_diff(FilamentCatalog::colorKeyTokens((string) $color), $typeTokens)));
        sort($colorTokens);

        return implode(' ', $brandTokens).'|'.implode(' ', $typeTokens).'|'.implode(' ', $colorTokens)
            .($grams === null ? '' : '|'.$grams);
    }

    /** @return list<string> */
    private static function tokens(?string $value): array
    {
        return array_values(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(trim((string) $value))) ?: [],
            fn (string $token) => $token !== '',
        ));
    }
}
