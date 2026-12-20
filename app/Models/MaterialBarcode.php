<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Toote EAN-kood. Tootel võib neid olla mitu (rulliga, täitepakk, uus pakend),
 * aga üks kood kuulub alati ühele tootele.
 *
 * @property int $id
 * @property int $material_id
 * @property string $ean
 */
#[Fillable(['material_id', 'ean'])]
class MaterialBarcode extends Model
{
    /** @return BelongsTo<Material, $this> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
