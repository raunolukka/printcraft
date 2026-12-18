<?php

namespace App\Support\ThreeMf;

use InvalidArgumentException;

/**
 * Bambu Studio või OrcaSlicer'i 3MF-i fail Metadata/slice_info.config: iga viilutatud plaadi
 * printimisaeg, kaal, detailide arv ja kasutatud filamendid.
 */
final class SliceInfo
{
    /** Suurim lubatud XML-i suurus baitides (tavaline fail on 5–50 kB). */
    public const MAX_BYTES = 1_000_000;

    /**
     * @param  list<array{index: int, seconds: int, grams: float, objects: int, filaments: list<array{type: string, color: string, grams: float}>}>  $plates
     */
    public function __construct(
        public readonly array $plates,
    ) {}

    public static function parse(string $xml): self
    {
        if ($xml === '' || strlen($xml) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Viilutamise andmed on tühjad või liiga suured.');
        }

        // DOCTYPE-i ei luba: nii ei saa failis olla väliseid ega laienevaid entiteete
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new InvalidArgumentException("Viilutamise andmed ei ole Bambu Studio ega OrcaSlicer'i vormingus.");
        }

        $previous = libxml_use_internal_errors(true);
        $root = simplexml_load_string($xml, options: LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($root === false || $root->getName() !== 'config') {
            throw new InvalidArgumentException("Viilutamise andmed ei ole Bambu Studio ega OrcaSlicer'i vormingus.");
        }

        $plates = [];

        foreach ($root->plate as $plate) {
            $meta = [];
            foreach ($plate->metadata as $item) {
                $meta[(string) $item['key']] = (string) $item['value'];
            }

            // Viilutamata plaadil pole aega ega kaalu
            if (! isset($meta['prediction']) || ! is_numeric($meta['prediction'])) {
                continue;
            }

            $filaments = [];
            foreach ($plate->filament as $filament) {
                $grams = (float) $filament['used_g'];
                if ($grams <= 0) {
                    continue;
                }
                $filaments[] = [
                    'type' => trim((string) $filament['type']) ?: 'Tundmatu',
                    'color' => (string) $filament['color'],
                    'grams' => $grams,
                ];
            }

            $objects = 0;
            foreach ($plate->object as $object) {
                if ((string) $object['skipped'] !== 'true') {
                    $objects++;
                }
            }

            $plates[] = [
                'index' => (int) ($meta['index'] ?? count($plates) + 1),
                'seconds' => (int) round((float) $meta['prediction']),
                'grams' => is_numeric($meta['weight'] ?? null) ? (float) $meta['weight'] : array_sum(array_column($filaments, 'grams')),
                'objects' => $objects,
                'filaments' => $filaments,
            ];
        }

        if ($plates === []) {
            throw new InvalidArgumentException('Failis pole ühtegi viilutatud plaati.');
        }

        return new self($plates);
    }

    public function plateCount(): int
    {
        return count($this->plates);
    }

    public function totalSeconds(): int
    {
        return array_sum(array_column($this->plates, 'seconds'));
    }

    public function totalGrams(): float
    {
        return round(array_sum(array_column($this->plates, 'grams')), 2);
    }

    public function totalObjects(): int
    {
        return array_sum(array_column($this->plates, 'objects'));
    }

    /**
     * Filamendid kokku tüübi ja värvi kaupa, suurim kogus eespool.
     *
     * @return list<array{type: string, color: string, grams: float}>
     */
    public function filamentTotals(): array
    {
        $totals = [];

        foreach ($this->plates as $plate) {
            foreach ($plate['filaments'] as $filament) {
                $key = strtoupper($filament['type']).'|'.strtoupper($filament['color']);
                $totals[$key] ??= ['type' => $filament['type'], 'color' => $filament['color'], 'grams' => 0.0];
                $totals[$key]['grams'] += $filament['grams'];
            }
        }

        $totals = array_values($totals);
        foreach ($totals as &$total) {
            $total['grams'] = round($total['grams'], 2);
        }
        unset($total);

        usort($totals, fn ($a, $b) => $b['grams'] <=> $a['grams']);

        return $totals;
    }
}
