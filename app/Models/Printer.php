<?php

namespace App\Models;

use App\Support\Pricing\PrinterHourlyRate;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string|null $model
 * @property string|null $slicer_engine
 * @property string|null $slicer_profile
 * @property string|null $purchase_price
 * @property string $extra_costs
 * @property string $annual_maintenance
 * @property string $lifetime_years
 * @property string $utilization_percent
 * @property int $power_watts
 * @property int|null $build_x
 * @property int|null $build_y
 * @property int|null $build_z
 * @property string|null $notes
 * @property bool $is_active
 */
#[Fillable([
    'name', 'model', 'slicer_engine', 'slicer_profile', 'purchase_price', 'extra_costs', 'annual_maintenance', 'lifetime_years',
    'utilization_percent', 'power_watts', 'build_x', 'build_y', 'build_z', 'notes', 'is_active',
])]
class Printer extends Model
{
    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'extra_costs' => 'decimal:2',
            'annual_maintenance' => 'decimal:2',
            'lifetime_years' => 'decimal:1',
            'utilization_percent' => 'decimal:2',
            'power_watts' => 'integer',
            'build_x' => 'integer',
            'build_y' => 'integer',
            'build_z' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<Printer>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Printeri tunnihind €/h. Null, kui ostuhind on sisestamata.
     */
    public function hourlyRate(?PricingSetting $setting = null): ?float
    {
        return PrinterHourlyRate::calculate($this, $setting ?? PricingSetting::current());
    }

    /**
     * Tööala tekstina, nt "256 × 256 × 256".
     */
    public function buildVolumeLabel(): ?string
    {
        if (! $this->build_x || ! $this->build_y || ! $this->build_z) {
            return null;
        }

        return "{$this->build_x} × {$this->build_y} × {$this->build_z}";
    }

    /**
     * Slicer, millega selle printeri mudeleid slice'itakse (null, kui profiili pole määratud).
     */
    public function slicer(): ?\App\Support\Slicer\Slicer
    {
        if (! $this->slicer_profile) {
            return null;
        }

        return \App\Support\Slicer\Slicer::make($this->slicer_engine ?: \App\Support\Slicer\Slicer::BAMBU);
    }
}
