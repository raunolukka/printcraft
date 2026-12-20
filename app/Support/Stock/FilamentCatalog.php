<?php

namespace App\Support\Stock;

use RuntimeException;

/**
 * Tootjate filamendid ja värvitoonid SpoolmanDB-st (github.com/Donkie/SpoolmanDB, MIT litsents).
 * Fail resources/data/filament-catalog.json: üks rida = [tootja, sari, materjal, värv, hex, rulli grammid].
 * Uuendus: php artisan printcraft:filamendid
 */
final class FilamentCatalog
{
    public const SOURCE_ZIP = 'https://codeload.github.com/Donkie/SpoolmanDB/zip/refs/heads/main';

    /** Eestikeelsed värvinimed → ingliskeelsed sõnad tootjate värvinimedes. */
    private const COLOR_WORDS = [
        'must' => ['black'], 'valge' => ['white'], 'hall' => ['gray', 'grey'], 'punane' => ['red'],
        'sinine' => ['blue'], 'roheline' => ['green'], 'kollane' => ['yellow'], 'oranž' => ['orange'],
        'oranz' => ['orange'], 'lilla' => ['purple', 'violet', 'lilac', 'lavender'], 'violetne' => ['violet', 'purple'],
        'roosa' => ['pink'], 'pruun' => ['brown'], 'beež' => ['beige'], 'beez' => ['beige'],
        'läbipaistev' => ['clear', 'transparent', 'translucent'], 'labipaistev' => ['clear', 'transparent', 'translucent'],
        'naturaalne' => ['natural'], 'hõbe' => ['silver'], 'hobe' => ['silver'], 'hõbedane' => ['silver'],
        'kuld' => ['gold'], 'kuldne' => ['gold'], 'pronks' => ['bronze'], 'vask' => ['copper'],
        'tume' => ['dark'], 'hele' => ['light'], 'türkiis' => ['turquoise', 'cyan', 'teal'],
        'bordoo' => ['maroon', 'burgundy', 'wine'], 'oliiv' => ['olive'], 'piparmünt' => ['mint'],
        'münt' => ['mint'], 'puit' => ['wood'], 'marmor' => ['marble'], 'helendav' => ['glow'],
    ];

    /** Liitsõnad: kõik osad peavad sobima (tumehall = tume + hall). */
    private const COLOR_COMPOUNDS = [
        'tumehall' => ['tume', 'hall'], 'helehall' => ['hele', 'hall'], 'tumesinine' => ['tume', 'sinine'],
        'helesinine' => ['hele', 'sinine'], 'tumeroheline' => ['tume', 'roheline'], 'heleroheline' => ['hele', 'roheline'],
        'tumepunane' => ['tume', 'punane'], 'tumelilla' => ['tume', 'lilla'], 'helelilla' => ['hele', 'lilla'],
        'heleroosa' => ['hele', 'roosa'], 'tumepruun' => ['tume', 'pruun'], 'helepruun' => ['hele', 'pruun'],
        'türkiissinine' => ['türkiis'],
    ];

    /** @var list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: int|null}>|null */
    private static ?array $rows = null;

    public static function path(): string
    {
        return config('printcraft.filament_catalog', resource_path('data/filament-catalog.json'));
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: int|null}> */
    public static function rows(): array
    {
        if (self::$rows === null) {
            $json = is_file(self::path()) ? json_decode((string) file_get_contents(self::path()), true) : null;
            self::$rows = is_array($json['rows'] ?? null) ? $json['rows'] : [];
        }

        return self::$rows;
    }

    public static function forget(): void
    {
        self::$rows = null;
    }

    /**
     * Tootja värvid, mis sobivad sisestatud materjali ja värvinimega.
     *
     * @return list<array{brand: string, line: string, material: string, color: string, hex: string, grams: int|null}>
     */
    public static function search(string $brand, string $type, string $color = '', int $limit = 30): array
    {
        $brand = self::squash($brand);
        if ($brand === '') {
            return [];
        }

        $typeTokens = self::tokens($type);
        $groups = self::colorGroups($color);

        // Kõik värvisõnad peavad sobima; kui nii midagi ei leia, piisab ühest
        return self::find($brand, $typeTokens, $groups, true, $limit)
            ?: ($groups === [] ? [] : self::find($brand, $typeTokens, $groups, false, $limit));
    }

    /**
     * @param  list<string>  $typeTokens
     * @param  list<list<string>>  $groups
     * @return list<array{brand: string, line: string, material: string, color: string, hex: string, grams: int|null}>
     */
    private static function find(string $brand, array $typeTokens, array $groups, bool $all, int $limit): array
    {
        $results = [];
        $seen = [];

        foreach (self::rows() as [$maker, $line, $material, $name, $hex, $grams]) {
            $makerKey = self::squash($maker);
            if (! str_contains($makerKey, $brand) && ! str_contains($brand, $makerKey)) {
                continue;
            }

            // Materjal peab klappima (PETG ≠ PETG-CF); sarja sõnad (Basic, HF, Matte) ainult järjestavad
            if (array_diff(self::tokens($material), $typeTokens) !== []) {
                continue;
            }

            $lineTokens = self::tokens($line);
            $extra = array_diff($typeTokens, self::tokens($material));
            $score = count(array_diff($lineTokens, $extra)) * 3 - count(array_intersect($lineTokens, $extra)) * 5;
            if ($groups !== []) {
                $nameTokens = self::tokens("{$name} {$line}");
                $hits = count(array_filter($groups, fn ($group) => array_filter($group, fn ($word) => self::anyStartsWith($nameTokens, $word)) !== []));
                if ($hits === 0 || ($all && $hits < count($groups))) {
                    continue;
                }
                $score -= $hits * 10;
            }

            $key = mb_strtolower("{$maker}|{$line}|{$material}|{$name}|{$hex}");
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $results[] = [
                'score' => $score,
                'brand' => $maker,
                'line' => $line,
                'material' => $material,
                'color' => $name,
                'hex' => '#'.strtolower($hex),
                'grams' => $grams,
            ];
        }

        usort($results, fn ($a, $b) => [$a['score'], $a['line'], $a['color']] <=> [$b['score'], $b['line'], $b['color']]);

        return array_map(fn ($row) => array_diff_key($row, ['score' => true]), array_slice($results, 0, $limit));
    }

    /**
     * Teeb kataloogi SpoolmanDB lähtefailidest (kaust filaments/*.json).
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: int|null}>
     */
    public static function buildFromSources(string $dir): array
    {
        $rows = [];

        foreach (glob(rtrim($dir, '/\\').'/*.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            $maker = trim((string) ($data['manufacturer'] ?? ''));
            if ($maker === '' || ! is_array($data['filaments'] ?? null)) {
                continue;
            }

            foreach ($data['filaments'] as $filament) {
                $line = trim((string) preg_replace('/\s+/', ' ', str_replace('{color_name}', '', (string) ($filament['name'] ?? ''))));
                $material = trim((string) ($filament['material'] ?? ''));
                $grams = isset($filament['weights'][0]['weight']) ? (int) $filament['weights'][0]['weight'] : null;

                foreach ($filament['colors'] ?? [] as $color) {
                    $hex = $color['hex'] ?? ($color['hexes'][0] ?? null);
                    if (! is_string($hex) || ! preg_match('/^[0-9a-fA-F]{6}/', $hex) || $material === '') {
                        continue;
                    }
                    $rows[] = [$maker, $line, $material, trim((string) ($color['name'] ?? '')), strtolower(substr($hex, 0, 6)), $grams];
                }
            }
        }

        if ($rows === []) {
            throw new RuntimeException("Kaustas {$dir} pole SpoolmanDB filamendifaile.");
        }

        usort($rows, fn ($a, $b) => [$a[0], $a[2], $a[1], $a[3]] <=> [$b[0], $b[2], $b[1], $b[3]]);

        return $rows;
    }

    /** @param  list<array>  $rows */
    public static function write(array $rows, string $source): void
    {
        file_put_contents(self::path(), json_encode([
            'source' => $source,
            'license' => 'MIT, Donkie/SpoolmanDB',
            'updated' => date('Y-m-d'),
            'rows' => $rows,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        self::forget();
    }

    private static function squash(string $value): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($value));
    }

    /** @return list<string> */
    private static function tokens(string $value): array
    {
        return array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($value)) ?: [], fn ($t) => $t !== ''));
    }

    /**
     * Värvisõnad gruppidena: grupi sees sobib ükskõik milline sõna. Eesti sõnad tõlgitakse,
     * muud jäävad (tootja enda värvinimed, nt „Jade“).
     *
     * @return list<list<string>>
     */
    private static function colorGroups(string $value): array
    {
        $groups = [];
        foreach (self::tokens($value) as $token) {
            foreach (self::COLOR_COMPOUNDS[$token] ?? [$token] as $part) {
                $groups[] = self::COLOR_WORDS[$part] ?? [$part];
            }
        }

        return $groups;
    }

    /**
     * Värvi sõnad võrdlemiseks: eesti sõnad inglise keelde (esimene vaste), liitsõnad osadeks,
     * „grey“ = „gray“. Tootja enda värvinimed (nt „Jade“) jäävad.
     *
     * @return list<string>
     */
    public static function colorKeyTokens(string $value): array
    {
        $tokens = [];
        foreach (self::colorGroups($value) as $group) {
            $tokens[] = $group[0] === 'grey' ? 'gray' : $group[0];
        }

        return $tokens;
    }

    /** @param  list<string>  $haystack */
    private static function anyStartsWith(array $haystack, string $needle): bool
    {
        foreach ($haystack as $token) {
            if (str_starts_with($token, $needle)) {
                return true;
            }
        }

        return false;
    }
}
