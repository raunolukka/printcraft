<?php

namespace App\Models;

use App\Enums\DeliveryMethod;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $number
 * @property int $customer_id
 * @property string $title
 * @property string|null $description
 * @property OrderSource $source
 * @property OrderStatus $status
 * @property Carbon|null $due_date
 * @property DeliveryMethod|null $delivery_method
 * @property string|null $shipping_price transport kliendile, km-ta (ei ole detail)
 * @property Carbon $received_at
 * @property Carbon|null $answered_at
 * @property Carbon|null $completed_at
 * @property string|null $invoice_number
 * @property Carbon|null $invoice_date
 * @property PaymentStatus $payment_status
 * @property string|null $notes
 * @property array<string, mixed>|null $wall_letters
 */
#[Fillable([
    'number', 'customer_id', 'title', 'description', 'source', 'status', 'due_date', 'delivery_method', 'shipping_price',
    'received_at', 'answered_at', 'completed_at', 'invoice_number', 'invoice_date', 'payment_status', 'notes',
    'wall_letters',
])]
class Order extends Model
{
    /** Samad vaikeväärtused nagu andmebaasis, et värskelt loodud mudelil oleksid need kohe olemas */
    protected $attributes = [
        'source' => 'email',
        'status' => 'paring',
        'payment_status' => 'ootab',
    ];

    protected function casts(): array
    {
        return [
            'source' => OrderSource::class,
            'status' => OrderStatus::class,
            'delivery_method' => DeliveryMethod::class,
            'shipping_price' => 'decimal:2',
            'payment_status' => PaymentStatus::class,
            'wall_letters' => 'array',
            'due_date' => 'date',
            'received_at' => 'datetime',
            'answered_at' => 'datetime',
            'completed_at' => 'datetime',
            'invoice_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        // Valmimise aeg pannakse ise, kui töö jõuab „Valmis“ või „Üle antud“ staatusesse
        static::saving(function (Order $order) {
            if (! $order->isDirty('status')) {
                return;
            }

            $done = in_array($order->status, [OrderStatus::Ready, OrderStatus::Delivered], true);
            if ($done && $order->completed_at === null) {
                $order->completed_at = now();
            } elseif (! $done && $order->status !== OrderStatus::Cancelled) {
                $order->completed_at = null;
            }
        });
    }

    /**
     * Järgmine number kujul PC-2026-001. Kutsu tehingu sees, et kaks tellimust ei saaks sama numbrit.
     */
    public static function nextNumber(?int $year = null): string
    {
        $year ??= (int) now()->format('Y');
        $prefix = "PC-{$year}-";

        $last = static::query()
            ->where('number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->pluck('number')
            ->map(fn (string $number) => (int) substr($number, strlen($prefix)))
            ->max();

        $next = ($last ?? 0) + 1;

        return $prefix.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Loob tellimuse koos järgmise vaba numbriga.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function createWithNumber(array $attributes): self
    {
        return DB::transaction(fn () => static::create([
            ...$attributes,
            'number' => static::nextNumber(),
        ]));
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * @return HasMany<Quote, $this>
     */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class)->orderByDesc('version');
    }

    /**
     * @param  Builder<Order>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNotIn('status', [OrderStatus::Delivered->value, OrderStatus::Cancelled->value]);
    }

    /** Detailid + transport, km-ta. */
    public function total(): float
    {
        return $this->itemsTotal() + $this->shipping();
    }

    public function itemsTotal(): float
    {
        return (float) $this->items->sum('total_price');
    }

    public function shipping(): float
    {
        return (float) ($this->shipping_price ?? 0);
    }

    /**
     * Tootmise järg kogu tellimuse peale: prinditud tükid / tellitud tükid.
     *
     * @return array{done: int, total: int, percent: int|null}
     */
    public function progress(): array
    {
        // Prinditakse ainult kalkulaatoriga detaile; käsitsi read (modelleerimine jms) ei loe
        $printed = $this->items->reject(fn (OrderItem $item) => $item->isManual());
        $total = (int) $printed->sum(fn (OrderItem $item) => $item->partsTotal());
        $done = (int) $printed->sum(fn (OrderItem $item) => $item->printedCount());

        return [
            'done' => $done,
            'total' => $total,
            'percent' => $total > 0 ? (int) floor($done / $total * 100) : null,
        ];
    }

    public function cost(): float
    {
        return (float) $this->items->sum('cost');
    }

    /**
     * Päringule on vastamata kauem kui üks tööpäev.
     */
    public function isUnanswered(): bool
    {
        if ($this->answered_at !== null || $this->status !== OrderStatus::Inquiry) {
            return false;
        }

        return $this->received_at->copy()->addWeekday()->isPast();
    }

    public function isOverdue(): bool
    {
        return $this->due_date !== null
            && $this->status->isOpen()
            && $this->status !== OrderStatus::Ready
            && $this->due_date->endOfDay()->isPast();
    }
}
