<?php

namespace App\Support\Pricing;

/**
 * 3D-prindi hinnakalkulatsioon, sama loogika nagu PrintCraft_arvutuse_leht.xlsx:
 *
 *   K = Σ(g/1000 · €/kg) · raiskamistegur
 *     + printimisaeg · printeri tunnihind
 *     + (plaate · seadistus + järeltöötlus) / 60 · töö tunnihind
 *     + modelleerimise tunnid · modelleerimise tunnihind
 *     + ostetud detailid + pakend + saatmine
 *
 *   Hind = K / (1 − marginaal)
 *
 * Kõik summad on ilma käibemaksuta.
 */
final class PriceCalculator
{
    /** Marginaalid, mille hinnad kalkulaator näitab (%) */
    public const MARGINS = [30, 40, 50, 60, 70];

    /**
     * @param  list<array{grams: float, price_per_kg: float}>  $filaments
     * @return array{
     *     material: float, machine: float, labor: float, modeling: float, extras: float, shipping: float,
     *     total_cost: float, labor_minutes: float, grams: float,
     *     prices: array<int, array{margin: int, price: float, unit_price: float}>
     * }
     */
    public static function calculate(
        array $filaments,
        float $printHours,
        float $printerRate,
        int $plates,
        float $setupMinutesPerPlate,
        float $postMinutes,
        float $laborRate,
        float $modelingHours,
        float $modelingRate,
        float $wasteFactor,
        float $extras,
        float $packaging,
        float $shipping,
        int $quantity,
    ): array {
        $quantity = max(1, $quantity);
        $plates = max(0, $plates);

        $grams = 0.0;
        $material = 0.0;
        foreach ($filaments as $filament) {
            $grams += max(0.0, $filament['grams']);
            $material += max(0.0, $filament['grams']) / 1000 * max(0.0, $filament['price_per_kg']);
        }
        $material *= max(1.0, $wasteFactor);

        $machine = max(0.0, $printHours) * max(0.0, $printerRate);
        $laborMinutes = $plates * max(0.0, $setupMinutesPerPlate) + max(0.0, $postMinutes);
        $labor = $laborMinutes / 60 * max(0.0, $laborRate);
        $modeling = max(0.0, $modelingHours) * max(0.0, $modelingRate);
        $extras = max(0.0, $extras);
        $shippingTotal = max(0.0, $packaging) + max(0.0, $shipping);

        $total = $material + $machine + $labor + $modeling + $extras + $shippingTotal;

        $prices = [];
        foreach (self::MARGINS as $margin) {
            $price = self::priceForMargin($total, $margin);
            $prices[$margin] = [
                'margin' => $margin,
                'price' => $price,
                'unit_price' => $price / $quantity,
            ];
        }

        return [
            'material' => $material,
            'machine' => $machine,
            'labor' => $labor,
            'modeling' => $modeling,
            'extras' => $extras,
            'shipping' => $shippingTotal,
            'total_cost' => $total,
            'labor_minutes' => $laborMinutes,
            'grams' => $grams,
            'prices' => $prices,
        ];
    }

    public static function priceForMargin(float $cost, float $marginPercent): float
    {
        $marginPercent = min(95.0, max(0.0, $marginPercent));

        return $cost / (1 - $marginPercent / 100);
    }

    /**
     * Tegelik marginaal antud hinna juures (%), null kui hind on 0.
     */
    public static function marginForPrice(float $cost, float $price): ?float
    {
        if ($price <= 0) {
            return null;
        }

        return (1 - $cost / $price) * 100;
    }
}
