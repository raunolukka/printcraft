<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tellimuse detail koos kalkulatsiooniga. `calculation` hoiab kalkulaatori sisendid,
 * arvutamise hetke hinnad ja tulemuse, et vana hind ei muutuks hinnaparameetrite muutudes.
 *
 * @property int $id
 * @property int $order_id
 * @property string $name
 * @property int $quantity kliendile (tk või komplekti)
 * @property int $parts_per_unit mitu prinditavat detaili on ühes tükis/komplektis
 * @property int $printed_quantity
 * @property int|null $printer_id
 * @property string|null $materials
 * @property string $cost
 * @property string $total_price
 * @property int $print_minutes
 * @property int $plates
 * @property string $grams
 * @property array<string, mixed> $calculation
 * @property int|null $actual_labor_minutes
 * @property int|null $failed_attempts
 */
#[Fillable([
    'order_id', 'name', 'quantity', 'parts_per_unit', 'printed_quantity', 'printer_id', 'materials', 'cost', 'total_price', 'print_minutes',
    'plates', 'grams', 'calculation', 'actual_labor_minutes', 'failed_attempts', 'sort',
])]
class OrderItem extends Model
{
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'parts_per_unit' => 'integer',
            'printed_quantity' => 'integer',
            'cost' => 'decimal:2',
            'total_price' => 'decimal:2',
            'print_minutes' => 'integer',
            'plates' => 'integer',
            'grams' => 'decimal:2',
            'calculation' => 'array',
            'actual_labor_minutes' => 'integer',
            'failed_attempts' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Printer, $this>
     */
    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    /** Prinditavaid detaile kokku: kogus × detaile ühes tükis. */
    public function partsTotal(): int
    {
        return $this->quantity * max(1, (int) ($this->parts_per_unit ?? 1));
    }

    /** Prinditud detailid, kuni vajaliku arvuni. */
    public function printedCount(): int
    {
        return min(max(0, $this->printed_quantity), $this->partsTotal());
    }

    /** Käsitsi lisatud rida (ilma kalkulaatorita). */
    public function isManual(): bool
    {
        return (bool) ($this->calculation['manual'] ?? false);
    }

    public function unitPrice(): float
    {
        return (float) $this->total_price / max(1, $this->quantity);
    }

    /**
     * Marginaal pakkumise hinna järgi (%).
     */
    public function margin(): ?float
    {
        $price = (float) $this->total_price;

        return $price > 0 ? (1 - (float) $this->cost / $price) * 100 : null;
    }

    /**
     * Tegelik kulu, kui tööaeg erines planeeritust. Ebaõnnestunud katse = üks plaat materjali ja aega uuesti.
     */
    public function actualCost(): ?float
    {
        if ($this->actual_labor_minutes === null && $this->failed_attempts === null) {
            return null;
        }

        $c = $this->calculation;
        $result = $c['result'] ?? [];
        $rates = $c['rates'] ?? [];
        $cost = (float) $this->cost;

        if ($this->actual_labor_minutes !== null) {
            $planned = (float) ($result['labor_minutes'] ?? 0);
            $cost += ($this->actual_labor_minutes - $planned) / 60 * (float) ($rates['labor_rate'] ?? 0);
        }

        if ($this->failed_attempts) {
            $plates = max(1, $this->plates);
            $perPlate = ((float) ($result['material'] ?? 0) + (float) ($result['machine'] ?? 0)) / $plates;
            $cost += $this->failed_attempts * $perPlate;
        }

        return $cost;
    }

    public function actualMargin(): ?float
    {
        $actual = $this->actualCost();
        $price = (float) $this->total_price;

        return $actual !== null && $price > 0 ? (1 - $actual / $price) * 100 : null;
    }
}
