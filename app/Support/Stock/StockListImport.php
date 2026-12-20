<?php

namespace App\Support\Stock;

use App\Models\Material;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Laonimekiri tekstina (näiteks Claude'i koostatud karpide piltide põhjal) → eelvaade → lattu.
 *
 * Üks rida = üks toode: tootja; materjal; värv; rulle; rulli kaal; EAN; rulli hind.
 * Eraldaja on semikoolon, tabulaator või püstkriips. Kolm viimast on valikulised.
 * Olemasolev toode (sama EAN või sama tootja, materjal, värv ja kaal) saab rullid juurde,
 * muu tuleb uue tootena. Inventuuri korral saab nimekirja kogus (sama toote read kokku)
 * toote laoseisuks.
 */
final class StockListImport
{
    /**
     * @return list<array{line: int, brand: string, type: string, color: string, rolls: int, grams: int, ean: string|null,
     *     price: float|null, hex: string|null, name: string, match_id: int|null, match_name: string|null, error: string|null, same_as: int|null}>
     */
    public static function parse(string $text): array
    {
        $rows = [];
        $newProducts = [];

        foreach (preg_split('/\R/u', $text) ?: [] as $index => $raw) {
            $line = trim($raw);
            if ($line === '' || str_starts_with($line, '#') || preg_match('/^tootja\s*[;|\t]/iu', $line)) {
                continue;
            }

            $cells = array_map('trim', preg_split('/\s*[;\t|]\s*/u', $line) ?: []);
            [$brand, $type, $color] = [$cells[0] ?? '', $cells[1] ?? '', $cells[2] ?? ''];

            $row = [
                'line' => $index + 1,
                'brand' => mb_substr($brand, 0, 60),
                'type' => mb_substr($type, 0, 30),
                'color' => mb_substr($color, 0, 40),
                'rolls' => self::integer($cells[3] ?? '') ?? 1,
                'grams' => self::grams($cells[4] ?? '') ?? 1000,
                'ean' => null,
                'price' => null,
                'hex' => null,
                'name' => '',
                'match_id' => null,
                'match_name' => null,
                'error' => null,
                'same_as' => null,
                'group' => '',
                'current' => 0,
            ];

            // Kood ja hind võivad olla kumbas järjekorras tahes
            foreach ([5, 6] as $column) {
                $value = $cells[$column] ?? '';
                if ($value === '') {
                    continue;
                }
                // Hind: kuni 4 numbrit ja kuni 2 komakohta (nt 15,90). Muu on triipkood.
                if (preg_match('/^\d{1,4}([.,]\d{1,2})?\s*€?$/u', $value)) {
                    $row['price'] = self::number($value);
                } else {
                    $row['ean'] = Ean::normalize($value);
                    $row['error'] ??= $row['ean'] === null ? "Kood {$value} ei ole korrektne triipkood." : null;
                }
            }

            if ($row['brand'] === '' || $row['type'] === '') {
                $row['error'] ??= 'Tootja või materjal puudub.';
            }
            if ($row['rolls'] < 1 || $row['rolls'] > 200) {
                $row['error'] ??= 'Rullide arv peab olema 1–200.';
            }

            $row = self::resolve($row);
            $row['group'] = $row['match_id'] ? 'm'.$row['match_id'] : 'n'.$row['line'];

            // Sama uus toode mitmel real: rullid lähevad esimesena loodud tootele
            $key = ProductKey::of($row['brand'], $row['type'], $row['color'], $row['grams']);
            if ($row['error'] === null && $row['match_id'] === null && $key !== null) {
                $row['same_as'] = $newProducts[$key] ?? null;
                $newProducts[$key] ??= $row['line'];
                $row['group'] = 'n'.($row['same_as'] ?? $row['line']);
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Kinnitatud read lattu. Iga rida otsitakse uuesti, et sama toode nimekirjas kaks korda
     * liidetaks esimesena loodule. Inventuuri korral saab toote laoseisuks tema ridade summa.
     *
     * Inventuuril saab ka nimekirjast puuduvad tooted nulli panna (kogu ladu loeti üle).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{created: int, updated: int, rolls: int, zeroed: int}
     */
    public static function apply(array $rows, ?User $user, bool $inventory = false, bool $zeroOthers = false): array
    {
        return DB::transaction(function () use ($rows, $user, $inventory, $zeroOthers) {
            $result = ['created' => 0, 'updated' => 0, 'rolls' => 0, 'zeroed' => 0];
            /** @var array<int, array{material: Material, rolls: int, price: float|null}> $counted */
            $counted = [];

            foreach ($rows as $row) {
                $row = self::resolve($row);
                if ($row['error'] !== null) {
                    continue;
                }

                $material = $row['match_id'] ? Material::find($row['match_id']) : null;

                if ($material === null) {
                    $material = Material::create([
                        'brand' => $row['brand'],
                        'type' => $row['type'],
                        'color_name' => $row['color'] ?: null,
                        'color_hex' => $row['hex'],
                        'roll_grams' => $row['grams'],
                    ]);
                    $result['created']++;
                } else {
                    $result['updated']++;
                }

                if ($row['ean'] !== null) {
                    $material->addBarcode($row['ean']);
                }

                if ($inventory) {
                    $counted[$material->id] ??= ['material' => $material, 'rolls' => 0, 'price' => null];
                    $counted[$material->id]['rolls'] += $row['rolls'];
                    $counted[$material->id]['price'] ??= $row['price'];

                    continue;
                }

                $material->adjustStock($row['rolls'], $user, 'Nimekirjast', $row['price']);
                $result['rolls'] += $row['rolls'];
            }

            foreach ($counted as ['material' => $material, 'rolls' => $rolls, 'price' => $price]) {
                $change = $rolls - $material->fresh()->stock_rolls;
                if ($change !== 0) {
                    $material->adjustStock($change, $user, 'Inventuur', $change > 0 ? $price : null);
                }
                $result['rolls'] += $change;
            }

            if ($inventory && $zeroOthers) {
                foreach (self::notCounted(array_keys($counted)) as $material) {
                    $result['rolls'] -= $material->stock_rolls;
                    $material->adjustStock(-$material->stock_rolls, $user, 'Inventuur: riiulis ei olnud');
                    $result['zeroed']++;
                }
            }

            return $result;
        });
    }

    /**
     * Laos olevad kinnitatud tooted, mida inventuuri nimekirjas pole.
     *
     * @param  list<int>  $countedIds
     * @return \Illuminate\Support\Collection<int, Material>
     */
    public static function notCounted(array $countedIds)
    {
        return Material::query()
            ->where('is_draft', false)
            ->where('stock_rolls', '>', 0)
            ->whereNotIn('id', $countedIds)
            ->orderBy('name')
            ->get();
    }

    /**
     * Toote nimi, värvitoon ja olemasolev toode (EAN, siis sama toode).
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function resolve(array $row): array
    {
        $probe = new Material([
            'brand' => $row['brand'],
            'type' => $row['type'],
            'color_name' => $row['color'] ?: null,
            'roll_grams' => $row['grams'],
        ]);
        $row['name'] = $probe->productName();
        $row['match_id'] = null;
        $row['match_name'] = null;

        if ($row['brand'] !== '' && $row['type'] !== '' && $row['color'] !== '') {
            $catalog = collect(FilamentCatalog::search($row['brand'], $row['type'], $row['color'], 30))
                ->first(fn (array $option) => strcasecmp($option['color'], $row['color']) === 0);
            $row['hex'] = $catalog['hex'] ?? $row['hex'] ?? null;
        }

        $byCode = $row['ean'] ? Material::findByEan($row['ean']) : null;
        $match = $byCode ?? ($row['brand'] !== '' && $row['type'] !== '' ? $probe->duplicate() : null);

        if ($byCode && $probe->productKey() !== null && $byCode->productKey() !== $probe->productKey()) {
            $row['error'] ??= "Kood {$row['ean']} on juba tootel {$byCode->name}.";
        }

        if ($match) {
            $row['match_id'] = $match->id;
            $row['match_name'] = $match->name;
        }
        $row['current'] = $match?->stock_rolls ?? 0;

        return $row;
    }

    private static function integer(string $value): ?int
    {
        return preg_match('/^\d+$/', trim($value)) ? (int) $value : null;
    }

    /** „1000“, „1000 g“, „1 kg“, „1.0kg“, „0,75 kg“ → grammid */
    private static function grams(string $value): ?int
    {
        $value = mb_strtolower(str_replace(',', '.', trim($value)));
        if (! preg_match('/^(\d+(?:\.\d+)?)\s*(kg|g)?$/', $value, $m)) {
            return null;
        }

        $grams = ($m[2] ?? '') === 'kg' || (float) $m[1] < 10 ? (float) $m[1] * 1000 : (float) $m[1];

        return $grams >= 100 && $grams <= 10000 ? (int) round($grams) : null;
    }

    private static function number(string $value): ?float
    {
        $value = str_replace([',', '€', ' '], ['.', '', ''], trim($value));

        return is_numeric($value) && (float) $value > 0 && (float) $value < 10000 ? round((float) $value, 2) : null;
    }
}
