<?php

namespace App\Support\Slicer;

/**
 * Slice'i tulemus: aeg ja materjal kokku ning plaatide kaupa.
 */
final class SliceResult
{
    /**
     * @param  list<array{seconds: float, grams: float, objects: int}>  $plates
     */
    public function __construct(
        public readonly array $plates,
        public readonly bool $supportUsed = false,
    ) {}

    /**
     * Bambu Studio käsurea result.json.
     *
     * @param  array<string, mixed>  $json
     */
    public static function fromResultJson(array $json): self
    {
        $plates = [];
        $support = false;

        foreach ($json['sliced_plates'] ?? [] as $plate) {
            $grams = 0.0;
            foreach ($plate['filaments'] ?? [] as $filament) {
                $grams += (float) ($filament['total_used_g'] ?? 0);
            }

            $times = $plate['feature_type_times'] ?? [];
            if (($times['Support'] ?? 0) > 0) {
                $support = true;
            }

            $plates[] = [
                'seconds' => (float) ($plate['total_predication'] ?? 0),
                'grams' => $grams,
                'objects' => count($plate['objects'] ?? []),
            ];
        }

        return new self($plates, $support);
    }

    /**
     * Kordab tulemust (sama plaat mitu korda) ja liidab teise tulemuse juurde.
     */
    public function times(int $count): self
    {
        $plates = [];
        for ($i = 0; $i < $count; $i++) {
            array_push($plates, ...$this->plates);
        }

        return new self($plates, $this->supportUsed);
    }

    public function plus(self $other): self
    {
        return new self([...$this->plates, ...$other->plates], $this->supportUsed || $other->supportUsed);
    }

    public function plateCount(): int
    {
        return count($this->plates);
    }

    public function seconds(): float
    {
        return array_sum(array_column($this->plates, 'seconds'));
    }

    public function grams(): float
    {
        return array_sum(array_column($this->plates, 'grams'));
    }

    public function objects(): int
    {
        return array_sum(array_column($this->plates, 'objects'));
    }

    /**
     * @return array{plates: int, seconds: int, grams: float, objects: int, support: bool, per_plate: list<array{seconds: float, grams: float, objects: int}>}
     */
    public function toArray(): array
    {
        return [
            'plates' => $this->plateCount(),
            'seconds' => (int) round($this->seconds()),
            'grams' => round($this->grams(), 2),
            'objects' => $this->objects(),
            'support' => $this->supportUsed,
            'per_plate' => $this->plates,
        ];
    }
}
