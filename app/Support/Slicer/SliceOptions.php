<?php

namespace App\Support\Slicer;

/**
 * Seaded, mida Printcraft iga töö jaoks muudab. Kõik muu tuleb Bambu süsteemiprofiilist.
 */
final class SliceOptions
{
    public const PATTERNS = [
        'grid' => 'Grid',
        'gyroid' => 'Gyroid',
        'zig-zag' => 'Zig-zag',
        'cubic' => 'Cubic',
        'line' => 'Line',
        'honeycomb' => 'Honeycomb',
        'adaptivecubic' => 'Adaptive cubic',
        'crosshatch' => 'Cross hatch',
    ];

    public const SEAMS = [
        'back' => 'Taga',
        'aligned' => 'Joondatud',
        'nearest' => 'Lähim',
        'random' => 'Juhuslik',
    ];

    public const SUPPORT_TYPES = [
        'normal(auto)' => 'Tavaline',
        'tree(auto)' => 'Puu',
    ];

    public function __construct(
        public readonly float $layerHeight = 0.20,
        /** Bambu protsessiprofiil (näiteks "0.16mm High Quality @BBL P2S"); tühi = kihi kõrguse järgi */
        public readonly ?string $process = null,
        public readonly int $walls = 4,
        public readonly int $infill = 15,
        /** Täite muster; tühi = profiili väärtus */
        public readonly ?string $pattern = null,
        public readonly ?int $topLayers = null,
        public readonly ?int $bottomLayers = null,
        public readonly bool $supports = false,
        public readonly string $supportType = 'normal(auto)',
        /** Toe nurk; tühi = profiili väärtus */
        public readonly ?int $supportAngle = null,
        public readonly string $seam = 'back',
        public readonly bool $fuzzySkin = false,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $int = fn ($key) => isset($data[$key]) && $data[$key] !== '' ? (int) $data[$key] : null;

        return new self(
            layerHeight: (float) ($data['layer_height'] ?? 0.20),
            process: trim((string) ($data['process'] ?? '')) ?: null,
            walls: $int('walls') ?? 4,
            infill: $int('infill') ?? 15,
            pattern: array_key_exists((string) ($data['pattern'] ?? ''), self::PATTERNS) ? $data['pattern'] : null,
            topLayers: $int('top_layers'),
            bottomLayers: $int('bottom_layers'),
            supports: filter_var($data['supports'] ?? false, FILTER_VALIDATE_BOOLEAN),
            supportType: array_key_exists((string) ($data['support_type'] ?? ''), self::SUPPORT_TYPES) ? $data['support_type'] : 'normal(auto)',
            supportAngle: $int('support_angle'),
            seam: array_key_exists((string) ($data['seam'] ?? ''), self::SEAMS) ? $data['seam'] : 'back',
            fuzzySkin: filter_var($data['fuzzy_skin'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'layer_height' => $this->layerHeight,
            'process' => $this->process,
            'walls' => $this->walls,
            'infill' => $this->infill,
            'pattern' => $this->pattern,
            'top_layers' => $this->topLayers,
            'bottom_layers' => $this->bottomLayers,
            'supports' => $this->supports,
            'support_type' => $this->supportType,
            'support_angle' => $this->supportAngle,
            'seam' => $this->seam,
            'fuzzy_skin' => $this->fuzzySkin,
        ];
    }

    /**
     * Protsessiprofiili väärtused, mis kirjutatakse süsteemiprofiili peale.
     * Bambu hoiab kõiki väärtusi tekstina.
     *
     * @return array<string, string>
     */
    public function processOverrides(): array
    {
        $density = max(0, min(100, $this->infill)).'%';

        $values = [
            'wall_loops' => (string) max(1, $this->walls),
            'sparse_infill_density' => $density,
            'skin_infill_density' => $density,
            'skeleton_infill_density' => $density,
            'enable_support' => $this->supports ? '1' : '0',
            'support_type' => $this->supportType,
            'seam_position' => $this->seam,
            'fuzzy_skin' => $this->fuzzySkin ? 'external' : 'none',
        ];

        if ($this->pattern !== null) {
            $values['sparse_infill_pattern'] = $this->pattern;
        }
        if ($this->supportAngle !== null) {
            $values['support_threshold_angle'] = (string) $this->supportAngle;
        }
        if ($this->topLayers !== null) {
            $values['top_shell_layers'] = (string) $this->topLayers;
        }
        if ($this->bottomLayers !== null) {
            $values['bottom_shell_layers'] = (string) $this->bottomLayers;
        }

        return $values;
    }
}
