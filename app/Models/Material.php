<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property string|null $slicer_filament
 * @property string|null $price_per_kg
 * @property bool $out_of_stock
 * @property bool $is_active
 */
#[Fillable(['name', 'description', 'slicer_filament', 'price_per_kg', 'out_of_stock', 'is_active'])]
class Material extends Model
{
    protected function casts(): array
    {
        return [
            'price_per_kg' => 'decimal:2',
            'out_of_stock' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<Material>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Filamendiprofiilid eelistuse järjekorras: määratud profiil, siis „Generic <nimi>“
     * (OrcaSlicer'i Creality ja Sovoli profiilides on üldised filamendid).
     *
     * @return list<string>
     */
    public function slicerFilaments(): array
    {
        return array_values(array_unique(array_filter([
            $this->slicer_filament,
            'Generic '.$this->name,
        ])));
    }
}
