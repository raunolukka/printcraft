<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Filamendi toode (näiteks Bambu PETG Basic, must) oma kilohinna ja laoseisuga.
 * Vanemad read on ainult materjali tüübid (PLA, PETG), neil pole tootjat ega EAN-i.
 *
 * @property int $id
 * @property string $name
 * @property string|null $brand
 * @property string|null $line
 * @property string|null $type
 * @property string|null $color_name
 * @property string|null $color_hex
 * @property string|null $ean
 * @property string|null $supplier_sku
 * @property \Carbon\CarbonImmutable|null $price_date
 * @property string|null $price_source
 * @property string|null $description
 * @property string|null $slicer_filament
 * @property string|null $price_per_kg
 * @property int $roll_grams
 * @property int $stock_rolls
 * @property bool $out_of_stock
 * @property bool $is_active
 * @property bool $is_draft
 */
#[Fillable([
    'name', 'brand', 'line', 'type', 'color_name', 'color_hex', 'ean', 'supplier_sku', 'description', 'slicer_filament',
    'price_per_kg', 'price_date', 'price_source', 'roll_grams', 'stock_rolls', 'out_of_stock', 'is_active', 'is_draft',
])]
class Material extends Model
{
    /** Materjalide tüübid valikuks (vabalt saab kirjutada ka muu). */
    public const TYPES = [
        'PLA', 'PLA Matte', 'PLA Silk', 'PLA-CF', 'PETG', 'PETG-HF', 'PETG-CF', 'ABS', 'ASA', 'TPU',
        'PC', 'PA', 'PA6-CF', 'PA12-CF', 'PET-CF', 'PPS-CF', 'HIPS', 'PVA',
    ];

    protected $attributes = [
        'roll_grams' => 1000,
        'stock_rolls' => 0,
    ];

    protected static function booted(): void
    {
        static::saving(function (Material $material) {
            // Tootja olemas: nimi tuleb tootjast, materjalist ja värvist
            if (filled($material->brand)) {
                $material->name = $material->uniqueName($material->productName());
            }

            if (! $material->exists || $material->isDirty('stock_rolls')) {
                $material->out_of_stock = $material->stock_rolls <= 0;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'price_per_kg' => 'decimal:2',
            'price_date' => 'date',
            'roll_grams' => 'integer',
            'stock_rolls' => 'integer',
            'out_of_stock' => 'boolean',
            'is_active' => 'boolean',
            'is_draft' => 'boolean',
        ];
    }

    /**
     * @param  Builder<Material>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->where('is_draft', false);
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest('id');
    }

    /**
     * Muudab laoseisu (+1 rull lattu, −1 rull kasutusse) ja kirjutab selle ajalukku.
     *
     * @throws RuntimeException kui laos pole piisavalt rulle
     */
    public function adjustStock(int $change, ?User $user = null, ?string $note = null, ?float $unitCost = null): StockMovement
    {
        return DB::transaction(function () use ($change, $user, $note, $unitCost) {
            /** @var Material $locked */
            $locked = static::query()->lockForUpdate()->findOrFail($this->id);

            $stock = $locked->stock_rolls + $change;
            if ($stock < 0) {
                throw new RuntimeException("{$locked->name}: laos pole rohkem rulle.");
            }

            $locked->update(['stock_rolls' => $stock]);
            $this->setRawAttributes($locked->getAttributes(), true);

            $movement = $locked->movements()->create([
                'user_id' => $user?->id,
                'change' => $change,
                'stock_after' => $stock,
                'unit_cost' => $change > 0 && $unitCost !== null && $unitCost > 0 ? round($unitCost, 4) : null,
                'note' => $note,
            ]);

            if ($movement->unit_cost !== null) {
                $locked->recalculatePrice();
                $this->setRawAttributes($locked->getAttributes(), true);
            }

            return $movement;
        });
    }

    /**
     * Ostud, millest keskmine hind tuleb: vastuvõetud või hinnaks arvestatud arvete read
     * (kingitused välja) ja käsitsi vastuvõtud, millel on rulli hind.
     *
     * @return array{rolls: int, cost: float, purchases: int, last: \Carbon\CarbonInterface|null}
     */
    public function purchaseTotals(): array
    {
        $lines = PurchaseInvoiceLine::query()
            ->where('material_id', $this->id)
            ->where('gift', false)
            ->where('unit_cost', '>', 0)
            ->whereHas('invoice', fn ($q) => $q->whereNotNull('prices_applied_at'))
            ->with('invoice:id,invoice_date')
            ->get();

        $manual = $this->movements()->getQuery()->reorder()->whereNotNull('unit_cost')->where('change', '>', 0)->get();

        // Tavaline kogum (mitte Eloquenti oma): sees on kuupäevad, mitte read
        $dates = $lines->toBase()->map(fn (PurchaseInvoiceLine $l) => $l->invoice?->invoice_date)
            ->merge($manual->toBase()->pluck('created_at')->all())
            ->filter();

        return [
            'rolls' => (int) $lines->sum('quantity') + (int) $manual->sum('change'),
            'cost' => (float) $lines->sum(fn (PurchaseInvoiceLine $l) => (float) $l->unit_cost * $l->quantity)
                + (float) $manual->sum(fn (StockMovement $m) => (float) $m->unit_cost * $m->change),
            'purchases' => $lines->count() + $manual->count(),
            'last' => $dates->max(),
        ];
    }

    /** Kas hind tuleb ostudest (siis käsitsi hinda ei muudeta). */
    public function hasPurchasePrice(): bool
    {
        return $this->purchaseTotals()['rolls'] > 0;
    }

    /**
     * Kilohind ostude keskmisest: kõigi ostetud rullide hinnad kogusega kaalutud.
     * Kui oste pole, jääb käsitsi sisestatud hind.
     */
    public function recalculatePrice(): void
    {
        $totals = $this->purchaseTotals();
        if ($totals['rolls'] <= 0) {
            return;
        }

        $averageRoll = $totals['cost'] / $totals['rolls'];
        $this->update([
            'price_per_kg' => round($averageRoll / max(0.001, $this->roll_grams / 1000), 2),
            'price_date' => $totals['last'],
            'price_source' => mb_substr("Keskmine, {$totals['rolls']} rulli", 0, 40),
        ]);
    }

    /** Nimi tootjast, materjalist ja värvist, näiteks „Bambu Lab PETG HF Dark Gray“. */
    public function productName(): string
    {
        $parts = array_filter([trim((string) $this->brand), trim((string) $this->type), trim((string) $this->color_name)]);

        return mb_substr(implode(' ', $parts) ?: (string) $this->name, 0, 150);
    }

    /** Sama nimega toode juba olemas (näiteks teine rulli suurus): lisa kaal, siis EAN-i lõpp. */
    private function uniqueName(string $name): string
    {
        $taken = fn (string $candidate) => static::query()
            ->where('name', $candidate)
            ->when($this->exists, fn ($q) => $q->whereKeyNot($this->getKey()))
            ->exists();

        foreach ([$name, "{$name} {$this->roll_grams} g", "{$name} {$this->roll_grams} g ".substr((string) $this->ean, -4)] as $candidate) {
            if (! $taken($candidate)) {
                return $candidate;
            }
        }

        return $name.' '.uniqid();
    }

    /** Materjal ilma sarjata: „PETG Basic“ → „PETG“, „PLA Matte“ → „PLA“. */
    public function baseType(): string
    {
        return strtok(trim((string) ($this->type ?: $this->name)), ' ') ?: (string) $this->name;
    }

    /** Ühe rulli hind kilohinna ja rulli kaalu järgi. */
    public function rollPrice(): ?float
    {
        return $this->price_per_kg === null ? null : round((float) $this->price_per_kg * $this->roll_grams / 1000, 2);
    }

    /**
     * Filamendiprofiilid eelistuse järjekorras: määratud profiil, siis „Generic <materjal>“
     * (OrcaSlicer'i Creality ja Sovoli profiilides on üldised filamendid).
     *
     * @return list<string>
     */
    public function slicerFilaments(): array
    {
        return array_values(array_unique(array_filter([
            $this->slicer_filament,
            'Generic '.$this->baseType(),
        ])));
    }
}
