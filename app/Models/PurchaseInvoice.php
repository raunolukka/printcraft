<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Filamendi ostuarve (Bambu Lab).
 *
 * @property int $id
 * @property string $supplier
 * @property string $invoice_number
 * @property string|null $order_number
 * @property \Carbon\CarbonImmutable|null $invoice_date
 * @property string|null $total
 * @property string|null $file_name
 * @property \Carbon\CarbonImmutable|null $prices_applied_at
 * @property \Carbon\CarbonImmutable|null $received_at
 */
#[Fillable([
    'supplier', 'invoice_number', 'order_number', 'invoice_date', 'total', 'file_name',
    'prices_applied_at', 'received_at', 'received_by', 'created_by',
])]
class PurchaseInvoice extends Model
{
    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'total' => 'decimal:2',
            'prices_applied_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    /** @return HasMany<PurchaseInvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseInvoiceLine::class)->orderBy('id');
    }
}
