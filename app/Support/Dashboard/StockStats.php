<?php

namespace App\Support\Dashboard;

use App\Models\Material;
use Illuminate\Support\Collection;

/**
 * Lao numbrid ülevaatele: väärtus (rullid × rulli hind, km-ta), rullid, otsas olevad tooted.
 * Arvelt loodud kinnitamata tooted (mustandid) on eraldi: need on laos, aga veel üle vaatamata.
 */
final class StockStats
{
    /** @param  Collection<int, Material>  $products */
    public function __construct(
        private readonly Collection $products,
        private readonly Collection $drafts,
    ) {}

    public static function make(): self
    {
        $all = Material::query()->where('is_active', true)->orderBy('name')->get();

        return new self($all->where('is_draft', false)->values(), $all->where('is_draft', true)->values());
    }

    private static function value(Material $m): float
    {
        return $m->stock_rolls * ($m->rollPrice() ?? 0.0);
    }

    /**
     * @return array{value: float, rolls: int, kg: float, products: int, out: int, unpriced_rolls: int, draft_rolls: int, drafts: int}
     */
    public function summary(): array
    {
        $inStock = $this->products->where('stock_rolls', '>', 0);

        return [
            'value' => round($this->products->sum(fn (Material $m) => self::value($m)), 2),
            'rolls' => (int) $this->products->sum('stock_rolls'),
            'kg' => round($this->products->sum(fn (Material $m) => $m->stock_rolls * $m->roll_grams) / 1000, 1),
            'products' => $inStock->count(),
            'out' => $this->products->where('stock_rolls', 0)->count(),
            'unpriced_rolls' => (int) $inStock->whereNull('price_per_kg')->sum('stock_rolls'),
            'draft_rolls' => (int) $this->drafts->sum('stock_rolls'),
            'drafts' => $this->drafts->count(),
        ];
    }

    /**
     * Väärtus ja rullid materjali kaupa (PLA Basic, PETG Matte …), suurim väärtus ees.
     *
     * @return list<array{label: string, value: float, rolls: int, products: int}>
     */
    public function byType(): array
    {
        return $this->products
            ->where('stock_rolls', '>', 0)
            // „PLA pure“ ja „PLA Pure“ on sama materjal
            // „PETG-HF“ = „PETG HF“, „PLA pure“ = „PLA Pure“
            ->groupBy(fn (Material $m) => trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($m->type ?: $m->name))))
            ->map(fn (Collection $group) => [
                'label' => $group->countBy(fn (Material $m) => trim($m->type ?: $m->name))->sortDesc()->keys()->first(),
                'value' => round($group->sum(fn (Material $m) => self::value($m)), 2),
                'rolls' => (int) $group->sum('stock_rolls'),
                'products' => $group->count(),
            ])
            ->sortBy([['value', 'desc'], ['rolls', 'desc'], ['label', 'asc']])
            ->values()
            ->all();
    }

    /**
     * Laos olevad tooted rullide arvu järgi.
     *
     * @return list<array{label: string, color: string|null, rolls: int, value: float}>
     */
    public function products(): array
    {
        return $this->products
            ->where('stock_rolls', '>', 0)
            ->sortBy([['stock_rolls', 'desc'], ['name', 'asc']])
            ->map(fn (Material $m) => [
                'label' => $m->name,
                'color' => $m->color_hex,
                'rolls' => $m->stock_rolls,
                'value' => round(self::value($m), 2),
            ])
            ->values()
            ->all();
    }

    /**
     * Otsas või viimane rull: need tuleb varsti tellida.
     *
     * @return Collection<int, Material>
     */
    public function low(): Collection
    {
        return $this->products->where('stock_rolls', '<=', 1)->sortBy([['stock_rolls', 'asc'], ['name', 'asc']])->values();
    }
}
