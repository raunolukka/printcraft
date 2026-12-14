<?php

namespace Tests\Feature;

use App\Models\PricingSetting;
use App\Models\Printer;
use App\Support\Pricing\PrinterHourlyRate;
use Tests\TestCase;

class PrinterHourlyRateTest extends TestCase
{
    /**
     * Exceli "Adv. Inputs" näide: 2000 €, hooldus 150 €/a, 3 aastat, 50%, 200 W, 0,30 €/kWh, puhver 1,3 → 0,32 €/h.
     */
    public function test_matches_excel_example(): void
    {
        $printer = new Printer([
            'purchase_price' => 2000,
            'extra_costs' => 0,
            'annual_maintenance' => 150,
            'lifetime_years' => 3,
            'utilization_percent' => 50,
            'power_watts' => 200,
        ]);

        $setting = new PricingSetting([
            'electricity_price' => 0.30,
            'buffer_factor' => 1.30,
        ]);

        $rate = PrinterHourlyRate::calculate($printer, $setting);

        $this->assertEqualsWithDelta(0.3204, $rate, 0.0001);
        $this->assertSame(0.32, round($rate, 2));
    }

    public function test_returns_null_without_purchase_price(): void
    {
        $printer = new Printer(['lifetime_years' => 3, 'utilization_percent' => 50, 'power_watts' => 200]);
        $setting = new PricingSetting(['electricity_price' => 0.30, 'buffer_factor' => 1.30]);

        $this->assertNull(PrinterHourlyRate::calculate($printer, $setting));
    }
}
