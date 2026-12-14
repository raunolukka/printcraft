<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Printcrafti hinnaparameetrid. Tabelis on alati üks rida.
 *
 * @property string $waste_factor
 * @property string $labor_rate
 * @property string|null $modeling_rate
 * @property string $electricity_price
 * @property string $buffer_factor
 * @property string $setup_minutes
 * @property int $quote_validity_days
 */
#[Fillable([
    'waste_factor', 'labor_rate', 'modeling_rate', 'electricity_price', 'buffer_factor',
    'setup_minutes', 'quote_validity_days', 'company_name', 'company_reg_code',
    'company_address', 'company_email', 'company_phone', 'company_bank_account',
])]
class PricingSetting extends Model
{
    protected function casts(): array
    {
        return [
            'waste_factor' => 'decimal:2',
            'labor_rate' => 'decimal:2',
            'modeling_rate' => 'decimal:2',
            'electricity_price' => 'decimal:3',
            'buffer_factor' => 'decimal:2',
            'setup_minutes' => 'decimal:1',
            'quote_validity_days' => 'integer',
        ];
    }

    /**
     * Kehtivad seaded. Kui rida puudub, luuakse see vaikeväärtustega.
     */
    public static function current(): self
    {
        $setting = static::query()->first();

        if ($setting === null) {
            $setting = static::create([
                'company_email' => 'info@printcraft.ee',
                'company_phone' => '+372 56824045',
            ])->refresh();
        }

        return $setting;
    }
}
