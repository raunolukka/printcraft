<?php

namespace App\Support\Pricing;

use App\Models\PricingSetting;
use App\Models\Printer;

/**
 * Printeri tunnihind, sama valem nagu PrintCraft_arvutuse_leht.xlsx (Adv. Inputs):
 *
 *   T = ((H + L + A·E) / (8760 · U · E) + W/1000 · k) · puhvertegur
 *
 * H ostuhind, L lisakulud, A hoolduskulu aastas, E eluiga aastates,
 * U hõivatus (0–1), W keskmine võimsus vattides, k elektri hind €/kWh.
 */
class PrinterHourlyRate
{
    public static function calculate(Printer $printer, PricingSetting $setting): ?float
    {
        if ($printer->purchase_price === null || $printer->purchase_price === '') {
            return null;
        }

        $years = (float) $printer->lifetime_years;
        $utilization = (float) $printer->utilization_percent / 100;

        if ($years <= 0 || $utilization <= 0) {
            return null;
        }

        $lifetimeCost = (float) $printer->purchase_price
            + (float) $printer->extra_costs
            + (float) $printer->annual_maintenance * $years;

        $capitalPerHour = $lifetimeCost / (8760 * $utilization * $years);
        $electricityPerHour = ((int) $printer->power_watts / 1000) * (float) $setting->electricity_price;

        return ($capitalPerHour + $electricityPerHour) * (float) $setting->buffer_factor;
    }
}
