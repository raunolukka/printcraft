<?php

namespace App\Support\Slicer;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * Slice'ib mudelid Bambu Studio käsurealt samade profiilidega, mida Printcraft programmi aknas kasutab.
 *
 * Profiilid kirjutatakse täielikult lahti (kõik päritud väärtused), Printcrafti seaded peale.
 * Bambu Studio arvutab aja ja grammid, G-koodi me ei hoia.
 */
class BambuSlicer
{
    public function __construct(
        private readonly BambuProfiles $profiles,
        private readonly string $executable,
        private readonly int $timeout = 600,
        private readonly string $bedType = 'Textured PEI Plate',
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            BambuProfiles::fromConfig(),
            (string) config('printcraft.slicer.bambu_studio'),
            (int) config('printcraft.slicer.timeout', 600),
            (string) config('printcraft.slicer.bed_type', 'Textured PEI Plate'),
        );
    }

    public function profiles(): BambuProfiles
    {
        return $this->profiles;
    }

    public function executable(): string
    {
        return $this->executable;
    }

    public function available(): bool
    {
        return is_file($this->executable) && $this->profiles->available();
    }

    /**
     * @param  list<array{path: string, copies: int}>  $models  orienteeritud STL-failid ja koopiate arv
     */
    public function slice(array $models, string $machine, string $filamentBase, SliceOptions $options): SliceResult
    {
        if ($models === []) {
            throw new SlicerException('Mudelit pole.');
        }

        $presets = $this->presets($machine, $filamentBase, $options);

        try {
            return $this->run($models, $presets);
        } catch (SlicerException $e) {
            // Kõik koopiad ühele plaadile ei mahu: leia, mitu mahub, ja arvuta plaadid läbi
            if ($e->doesNotFit() && count($models) === 1 && $models[0]['copies'] > 1) {
                return $this->sliceAcrossPlates($models[0], $presets);
            }

            throw $e;
        }
    }

    /**
     * Täielikud profiilid koos Printcrafti seadetega.
     *
     * @return array{machine: array<string, mixed>, process: array<string, mixed>, filament: array<string, mixed>}
     */
    public function presets(string $machine, string $filamentBase, SliceOptions $options): array
    {
        if (! $this->profiles->has('machine', $machine)) {
            throw new SlicerException("Bambu Studio ei tunne printerit „{$machine}“.");
        }

        $process = $options->process !== null && in_array($options->process, $this->profiles->processesFor($machine), true)
            ? $options->process
            : $this->profiles->processFor($machine, $options->layerHeight);
        if ($process === null) {
            throw new SlicerException(sprintf('Printeril pole %.2f mm kihi profiili.', $options->layerHeight));
        }

        $filament = $this->profiles->filamentFor($machine, $filamentBase);
        if ($filament === null) {
            throw new SlicerException("Filamendi profiili „{$filamentBase}“ ei leitud printerile {$machine}.");
        }

        $user = fn (array $preset, string $type, string $system) => array_replace($preset, [
            'name' => 'Printcraft '.$system,
            'inherits' => $system,
            'from' => 'User',
            'type' => $type,
        ]);

        $machinePreset = $user($this->profiles->resolve('machine', $machine), 'machine', $machine);

        $processPreset = $user($this->profiles->resolve('process', $process), 'process', $process);
        $processPreset = array_replace($processPreset, $options->processOverrides(), [
            'compatible_printers' => [$machine],
            // Plaat on projekti seade, mitte profiili oma. Vaikimisi oleks Cool Plate, millele PETG/ASA ei sobi.
            'curr_bed_type' => $this->bedType,
        ]);

        $filamentPreset = $user($this->profiles->resolve('filament', $filament), 'filament', $filament);
        $filamentPreset['compatible_printers'] = [$machine];
        $filamentPreset['filament_settings_id'] = [$filamentPreset['name']];

        unset($machinePreset['instantiation'], $processPreset['instantiation'], $filamentPreset['instantiation']);

        return [
            'machine' => $machinePreset,
            'process' => $processPreset,
            'filament' => $filamentPreset,
            'names' => ['machine' => $machine, 'process' => $process, 'filament' => $filament],
        ];
    }

    /**
     * @param  list<array{path: string, copies: int}>  $models
     * @param  array<string, mixed>  $presets
     */
    private function run(array $models, array $presets): SliceResult
    {
        $dir = storage_path('app/private/slicing/'.Str::uuid());
        File::ensureDirectoryExists($dir);

        try {
            $files = [];
            foreach (['machine', 'process', 'filament'] as $type) {
                $files[$type] = $dir.DIRECTORY_SEPARATOR.$type.'.json';
                File::put($files[$type], json_encode($presets[$type], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            }

            $command = [
                $this->executable,
                '--slice', '0',
                '--arrange', '1',
                '--orient', '0',
                '--curr-bed-type='.$this->bedType,
                '--outputdir', $dir,
                '--load-settings', $files['machine'].';'.$files['process'],
                '--load-filaments', $files['filament'],
                '--clone-objects', implode(',', array_map(fn ($m) => max(1, (int) $m['copies']), $models)),
                ...array_map(fn ($m) => $m['path'], $models),
            ];

            $process = Process::timeout($this->timeout)->run($command);

            $resultFile = $dir.DIRECTORY_SEPARATOR.'result.json';
            $json = is_file($resultFile) ? json_decode((string) file_get_contents($resultFile), true) : null;

            if (! is_array($json)) {
                throw new SlicerException('Bambu Studio ei andnud tulemust. '.trim(Str::limit($process->errorOutput() ?: $process->output(), 300)), $process->exitCode() ?? 0);
            }

            $code = (int) ($json['return_code'] ?? 0);
            if ($code !== 0) {
                throw new SlicerException($this->message($code, (string) ($json['error_string'] ?? '')), $code);
            }

            $result = SliceResult::fromResultJson($json);
            if ($result->plateCount() === 0) {
                throw new SlicerException('Bambu Studio ei slice\'inud ühtegi plaati.');
            }

            return $result;
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /**
     * Üks mudel, palju koopiaid: otsi suurim kogus, mis ühele plaadile mahub.
     *
     * @param  array{path: string, copies: int}  $model
     * @param  array<string, mixed>  $presets
     */
    private function sliceAcrossPlates(array $model, array $presets): SliceResult
    {
        $total = $model['copies'];
        $low = 1;
        $high = $total - 1;
        $best = null;
        $bestCount = 0;

        while ($low <= $high) {
            $count = intdiv($low + $high, 2);
            try {
                $best = $this->run([['path' => $model['path'], 'copies' => $count]], $presets);
                $bestCount = $count;
                $low = $count + 1;
            } catch (SlicerException $e) {
                if (! $e->doesNotFit()) {
                    throw $e;
                }
                $high = $count - 1;
            }
        }

        if ($best === null) {
            throw new SlicerException('Detail ei mahu printeri plaadile. Pööra detaili või vali suurem printer.', SlicerException::DOES_NOT_FIT);
        }

        $full = intdiv($total, $bestCount);
        $rest = $total % $bestCount;
        $result = $best->times($full);

        if ($rest > 0) {
            $result = $result->plus($this->run([['path' => $model['path'], 'copies' => $rest]], $presets));
        }

        return $result;
    }

    private function message(int $code, string $error): string
    {
        return match ($code) {
            SlicerException::DOES_NOT_FIT => 'Detail ei mahu plaadile või jääb osaliselt plaadist välja. Pööra detaili või vali suurem printer.',
            default => 'Bambu Studio viga '.$code.($error !== '' ? ': '.$error : ''),
        };
    }
}
