<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Arverida: üks filamendi toode ja värv, kogus ja tegelik rulli hind (soodustusega, km-ta).
 *
 * @property int $id
 * @property int $purchase_invoice_id
 * @property int|null $material_id
 * @property string $product
 * @property string $sku
 * @property string $color
 * @property string|null $color_code
 * @property string $packaging
 * @property int $grams
 * @property int $quantity
 * @property string $unit_cost
 * @property string $subtotal
 * @property bool $gift
 */
#[Fillable([
    'purchase_invoice_id', 'material_id', 'product', 'sku', 'color', 'color_code', 'packaging',
    'grams', 'quantity', 'unit_cost', 'subtotal', 'gift',
])]
class PurchaseInvoiceLine extends Model
{
    protected function casts(): array
    {
        return [
            'grams' => 'integer',
            'quantity' => 'integer',
            'unit_cost' => 'decimal:4',
            'subtotal' => 'decimal:2',
            'gift' => 'boolean',
        ];
    }

    /** @return BelongsTo<PurchaseInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    /** @return BelongsTo<Material, $this> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /** Kilohind selle rea järgi. */
    public function pricePerKg(): float
    {
        return $this->grams > 0 ? round((float) $this->unit_cost / ($this->grams / 1000), 2) : 0.0;
    }
}
