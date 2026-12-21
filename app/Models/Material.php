<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Support\Stock\Ean;
use App\Support\Stock\ProductKey;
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
 * @property-read string|null $ean esimene EAN-kood (koodid on tabelis material_barcodes)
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

    /** Loomisel antud EAN-kood: salvestatakse koodide tabelisse pärast toodet. */
    private ?string $pendingEan = null;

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

        static::saved(function (Material $material) {
            if ($material->pendingEan !== null) {
                $ean = $material->pendingEan;
                $material->pendingEan = null;
                $material->addBarcode($ean);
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

    /** @return HasMany<MaterialBarcode, $this> */
    public function barcodes(): HasMany
    {
        return $this->hasMany(MaterialBarcode::class)->orderBy('id');
    }

    /** Toode EAN-koodi järgi (ükskõik milline tootele lisatud kood). */
    public static function findByEan(string $ean): ?self
    {
        return static::query()->whereHas('barcodes', fn ($q) => $q->where('ean', $ean))->first();
    }

    /** `ean` loomisel ja testides: kood läheb koodide tabelisse. */
    public function setEanAttribute(?string $value): void
    {
        $this->pendingEan = filled($value) ? $value : null;
    }

    public function getEanAttribute(): ?string
    {
        if ($this->pendingEan !== null) {
            return $this->pendingEan;
        }

        return $this->exists ? $this->barcodes->first()?->ean : null;
    }

    /**
     * Lisab tootele EAN-koodi. Sama kood teisel tootel ei ole lubatud.
     *
     * @throws RuntimeException
     */
    public function addBarcode(string $code): MaterialBarcode
    {
        $ean = Ean::normalize($code) ?? throw new RuntimeException("Kood {$code} ei ole korrektne triipkood.");

        $existing = MaterialBarcode::with('material')->where('ean', $ean)->first();
        if ($existing && $existing->material_id !== $this->id) {
            throw new RuntimeException("Kood {$ean} on juba tootel {$existing->material?->name}.");
        }

        $barcode = $existing ?? $this->barcodes()->create(['ean' => $ean]);
        $this->unsetRelation('barcodes');

        return $barcode;
    }

    /** Koodid ühel real näitamiseks. */
    public function codesLabel(): string
    {
        $codes = $this->barcodes->pluck('ean');

        return $codes->isEmpty() ? 'kood puudub' : $codes->join(', ');
    }

    /** Tunnus topelttoodete leidmiseks (tootja, materjal, värv ja rulli kaal kirjapildist sõltumata). */
    public function productKey(): ?string
    {
        return ProductKey::of($this->brand, $this->type, $this->color_name, $this->roll_grams);
    }

    /** Laos juba olev sama toode (kinnitatud), kui see on olemas. */
    /**
     * Kui tootel hind puudub: hinnanguline kilohind sarnaste toodete järgi.
     * Järjekord: sama tootja ja tüüp → sama tüüp → sama tootja ja põhimaterjal → sama põhimaterjal.
     *
     * @param  iterable<Material>|null  $priced  hinnaga tooted (et mitu rida ei teeks igaüks päringut)
     * @return array{price: float, basis: string}|null
     */
    public function estimatedPricePerKg(?iterable $priced = null): ?array
    {
        if ($this->price_per_kg !== null) {
            return null;
        }

        $priced = collect($priced ?? static::query()->whereNotNull('price_per_kg')->get(['id', 'brand', 'type', 'name', 'price_per_kg']))
            ->filter(fn (Material $m) => $m->id !== $this->id && $m->price_per_kg !== null);

        $type = self::typeKey($this->type ?: $this->name);
        $base = self::baseMaterial($type);
        $brand = mb_strtolower(trim((string) $this->brand));
        $sameBrand = fn (Material $m) => $brand !== '' && mb_strtolower(trim((string) $m->brand)) === $brand;
        $label = trim(($this->brand ?? '').' ');

        $steps = [
            [fn (Material $m) => $sameBrand($m) && self::typeKey($m->type ?: $m->name) === $type, $label.($this->type ?: $type)],
            [fn (Material $m) => self::typeKey($m->type ?: $m->name) === $type, ($this->type ?: $type).', kõik tootjad'],
            [fn (Material $m) => $sameBrand($m) && $base !== null && self::baseMaterial(self::typeKey($m->type ?: $m->name)) === $base, $label.mb_strtoupper((string) $base)],
            [fn (Material $m) => $base !== null && self::baseMaterial(self::typeKey($m->type ?: $m->name)) === $base, mb_strtoupper((string) $base).', kõik tootjad'],
        ];

        foreach ($steps as [$match, $basis]) {
            $pool = $priced->filter($match);
            if ($pool->isNotEmpty()) {
                return [
                    'price' => round((float) $pool->avg(fn (Material $m) => (float) $m->price_per_kg), 2),
                    'basis' => $basis.' keskmine ('.$pool->count().' toodet)',
                ];
            }
        }

        return null;
    }

    /** Kilohind arvutuseks: oma hind või hinnang. */
    public function effectivePricePerKg(?iterable $priced = null): ?float
    {
        return $this->price_per_kg !== null
            ? (float) $this->price_per_kg
            : ($this->estimatedPricePerKg($priced)['price'] ?? null);
    }

    /** „Matte PLA“ = „PLA Matte“, „PETG-HF“ = „PETG HF“; „basic“ ei loe. */
    public static function typeKey(?string $type): string
    {
        $tokens = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) $type), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $tokens = array_values(array_diff($tokens, ['basic']));
        sort($tokens);

        return implode(' ', $tokens);
    }

    private static function baseMaterial(string $typeKey): ?string
    {
        foreach (['pla', 'petg', 'abs', 'asa', 'tpu', 'pc', 'pa', 'pet', 'pps', 'hips', 'pva'] as $base) {
            if (in_array($base, explode(' ', $typeKey), true)) {
                return $base;
            }
        }

        return null;
    }

    public function duplicate(): ?self
    {
        $key = $this->productKey();
        if ($key === null) {
            return null;
        }

        return static::query()
            ->where('is_draft', false)
            ->whereNotNull('brand')
            ->when($this->exists, fn ($q) => $q->whereKeyNot($this->getKey()))
            ->orderByDesc('is_active')
            ->orderByDesc('stock_rolls')
            ->get()
            ->first(fn (Material $other) => $other->productKey() === $key);
    }

    /**
     * Liidab selle toote teise külge: rullid, koodid, ostud, laoajalugu ja kalkulatsioonid
     * lähevad sinna, see toode kustub. Keskmine hind arvutatakse kõigi ostude põhjal uuesti.
     */
    public function mergeInto(Material $target, ?User $user = null): Material
    {
        if ($this->is($target)) {
            throw new RuntimeException('Toodet ei saa iseendaga liita.');
        }

        return DB::transaction(function () use ($target, $user) {
            /** @var Material $source */
            $source = static::query()->lockForUpdate()->findOrFail($this->id);
            /** @var Material $target */
            $target = static::query()->lockForUpdate()->findOrFail($target->id);

            MaterialBarcode::where('material_id', $source->id)->update(['material_id' => $target->id]);
            PurchaseInvoiceLine::where('material_id', $source->id)->update(['material_id' => $target->id]);
            StockMovement::where('material_id', $source->id)->update(['material_id' => $target->id]);
            self::remapCalculations($source->id, $target->id);

            $fill = [];
            foreach (['supplier_sku', 'color_hex', 'description', 'slicer_filament'] as $field) {
                if (blank($target->{$field}) && filled($source->{$field})) {
                    $fill[$field] = $source->{$field};
                }
            }
            if ($target->price_per_kg === null && $source->price_per_kg !== null) {
                $fill += [
                    'price_per_kg' => $source->price_per_kg,
                    'price_date' => $source->price_date,
                    'price_source' => $source->price_source,
                ];
            }

            $rolls = $source->stock_rolls;
            $name = $source->name;
            $source->delete();

            // Salvestamine arvutab ka nime uuesti (topelttoote järelliide „1000 g“ kaob)
            $target->fill($fill + ['stock_rolls' => $target->stock_rolls + $rolls])->save();

            if ($rolls !== 0) {
                $target->movements()->create([
                    'user_id' => $user?->id,
                    'change' => 0,
                    'stock_after' => $target->stock_rolls,
                    'note' => mb_substr("Liidetud: {$name}, {$rolls} rulli", 0, 100),
                ]);
            }

            $target->recalculatePrice();

            return $target->refresh();
        });
    }

    /** Tellimuste kalkulatsioonides viitab materjal uuele tootele. */
    private static function remapCalculations(int $from, int $to): void
    {
        $remap = function (mixed $value) use (&$remap, $from, $to): mixed {
            if (! is_array($value)) {
                return $value;
            }
            foreach ($value as $key => $item) {
                $value[$key] = $key === 'material_id' && (int) $item === $from && $item !== null ? $to : $remap($item);
            }

            return $value;
        };

        OrderItem::query()->where('calculation', 'like', '%material_id%')->each(function (OrderItem $item) use ($remap) {
            $calculation = $remap($item->calculation);
            if ($calculation !== $item->calculation) {
                $item->update(['calculation' => $calculation]);
            }
        });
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
