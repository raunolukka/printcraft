<?php

namespace App\Models;

use App\Enums\DeliveryMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Hinnapakkumine. `lines` hoiab ridu koostamise hetke seisuga, nii et PDF ja summa ei muutu hiljem.
 *
 * @property int $id
 * @property int $order_id
 * @property string $number
 * @property int $version
 * @property Carbon $issued_at
 * @property int $valid_days
 * @property Carbon $valid_until
 * @property string $language
 * @property string|null $lead_time
 * @property DeliveryMethod|null $delivery_method
 * @property string|null $note
 * @property string $total
 * @property list<array{name: string, materials: string|null, quantity: int, unit_price: float, total: float}> $lines
 * @property string|null $pdf_path
 */
#[Fillable([
    'order_id', 'number', 'version', 'issued_at', 'valid_days', 'valid_until', 'language', 'lead_time',
    'delivery_method', 'note', 'total', 'shipping', 'lines', 'pdf_path', 'created_by',
])]
class Quote extends Model
{
    /** Valitavad kehtivused päevades */
    public const VALIDITY_DAYS = [3, 7, 14];

    protected function casts(): array
    {
        return [
            'issued_at' => 'date',
            'valid_until' => 'date',
            'valid_days' => 'integer',
            'version' => 'integer',
            'total' => 'decimal:2',
            'shipping' => 'decimal:2',
            'lines' => 'array',
            'delivery_method' => DeliveryMethod::class,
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function fileName(): string
    {
        return ($this->language === 'en' ? 'Quotation-' : 'Hinnapakkumine-').$this->number.'.pdf';
    }
}
