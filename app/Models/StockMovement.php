<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Laoseisu muutus: +1 rull lattu, −1 rull kasutusse.
 *
 * @property int $id
 * @property int $material_id
 * @property int|null $user_id
 * @property int $change
 * @property int $stock_after
 * @property string|null $unit_cost rulli hind km-ta (käsitsi vastuvõtt)
 * @property string|null $note
 */
#[Fillable(['material_id', 'user_id', 'change', 'stock_after', 'unit_cost', 'note'])]
class StockMovement extends Model
{
    protected function casts(): array
    {
        return [
            'change' => 'integer',
            'stock_after' => 'integer',
            'unit_cost' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<Material, $this> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
