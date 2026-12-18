<?php

namespace App\Support\Slicer;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * Slice'ib mudelid käsurealt samade profiilidega, mida Printcraft programmi aknas kasutab:
 * Bambu printerid Bambu Studioga, Creality ja Sovol OrcaSlicer'iga (sama käsurida, Orca on Bambu Studio haru).
 *
 * Profiilid kirjutatakse täielikult lahti (kõik päritud väärtused), Printcrafti seaded peale.
 * Aeg ja grammid loetakse result.json failist või G-koodi päisest, G-koodi me ei hoia.
 */
class Slicer
{
    public const BAMBU = 'bambu';

    public const ORCA = 'orca';

    public const ENGINES = [
        self::BAMBU => 'Bambu Studio',
        self::ORCA => 'OrcaSlicer',
    ];

    /**
     * @param  list<SlicerProfiles>  $profileSets  tootjate profiilid (Bambu: BBL, Orca: Creality, Sovol, …)
     */
    public function __construct(
        public readonly string $engine,
        private readonly string $executable,
        private readonly array $profileSets,
        private readonly int $timeout = 600,
        private readonly string $bedType = 'Textured PEI Plate',
    ) {}

    public static function make(string $engine = self::BAMBU): self
    {
        $config = config('printcraft.slicer');
        $windows = PHP_OS_FAMILY === 'Windows';
        $appData = $windows ? (getenv('APPDATA') ?: (getenv('USERPROFILE') ? getenv('USERPROFILE').'\\AppData\\Roaming' : null)) : null;

        if ($engine === self::ORCA) {
            $executable = (string) $config['orca_slicer'];
            $installed = dirname($executable).DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'profiles';
            $bases = array_values(array_filter([
                $config['orca_profiles'] ?? null,
                // php artisan printcraft:orca-profiles laeb siia JSON-profiilid
                // (uuem OrcaSlicer hoiab paigalduses ainult .opc vahemälu, mida lugeda ei saa)
                storage_path('app/slicer-profiles/orca'),
                // OrcaSlicer hoiab uuendatud profiile AppData kaustas, aga ainult kasutatud tootjate omi
                $appData ? $appData.'\\OrcaSlicer\\system' : null,
                $installed,
            ]));

            // Iga tootja jaoks esimene kaust, kus tema profiilid olemas on
            $vendorDir = function (string $vendor) use ($bases): string {
                foreach ($bases as $base) {
                    if (is_file($base.DIRECTORY_SEPARATOR.$vendor.'.json')) {
                        return $base.DIRECTORY_SEPARATOR.$vendor;
                    }
                }

                return $bases[0].DIRECTORY_SEPARATOR.$vendor;
            };

            $library = new SlicerProfiles($vendorDir('OrcaFilamentLibrary'));
            $sets = array_map(
                fn (string $vendor) => new SlicerProfiles($vendorDir($vendor), [$library]),
                (array) ($config['orca_vendors'] ?? ['Creality', 'Sovol']),
            );
        } else {
            $engine = self::BAMBU;
            $executable = (string) $config['bambu_studio'];
            $dir = $config['profiles'] ?? null;
            // Bambu Studio uuendab profiile ise ja hoiab uusimaid kasutaja AppData kaustas,
            // nii on tulemus sama mis programmi aknas
            if (! $dir && $appData && is_file($appData.'\\BambuStudio\\system\\BBL.json')) {
                $dir = $appData.'\\BambuStudio\\system\\BBL';
            }
            $dir ??= dirname($executable).DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'profiles'.DIRECTORY_SEPARATOR.'BBL';
            $sets = [new SlicerProfiles($dir)];
        }

        return new self($engine, $executable, $sets, (int) ($config['timeout'] ?? 600), (string) ($config['bed_type'] ?? 'Textured PEI Plate'));
    }

    public function name(): string
    {
        return self::ENGINES[$this->engine];
    }

    public function executable(): string
    {
        return $this->executable;
    }

    /**
     * @return list<SlicerProfiles>
     */
    public function profileSets(): array
    {
        return $this->profileSets;
    }

    public function available(): bool
    {
        return is_file($this->executable) && $this->availableProfiles() !== [];
    }

    /**
     * @return list<SlicerProfiles>
     */
    public function availableProfiles(): array
    {
        return array_values(array_filter($this->profileSets, fn (SlicerProfiles $p) => $p->available()));
    }

    public function profilesFor(string $machine): ?SlicerProfiles
    {
        foreach ($this->availableProfiles() as $profiles) {
            if ($profiles->has('machine', $machine)) {
                return $profiles;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function machines(): array
    {
        $names = [];
        foreach ($this->availableProfiles() as $profiles) {
            array_push($names, ...$profiles->machines());
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    public function processesFor(string $machine): array
    {
        return $this->profilesFor($machine)?->processesFor($machine) ?? [];
    }

    /**
     * @return list<string>
     */
    public function filamentBases(): array
    {
        $bases = [];
        foreach ($this->availableProfiles() as $profiles) {
            array_push($bases, ...$profiles->filamentBases());
        }
        $bases = array_values(array_unique($bases));
        sort($bases, SORT_NATURAL | SORT_FLAG_CASE);

        return $bases;
    }

    /**
     * Esimene filament nimekirjast, mis sellele printerile olemas on.
     *
     * @param  list<string>  $bases
     */
    public function filamentFor(string $machine, array $bases): ?string
    {
        $profiles = $this->profilesFor($machine);
        foreach ($bases as $base) {
            if ($base !== '' && ($found = $profiles?->filamentFor($machine, $base))) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @param  list<array{path: string, copies: int}>  $models  orienteeritud STL-failid ja koopiate arv
     * @param  list<string>|string  $filaments  filamendi põhinimed eelistuse järjekorras
     */
    public function slice(array $models, string $machine, array|string $filaments, SliceOptions $options): SliceResult
    {
        if ($models === []) {
            throw new SlicerException('Mudelit pole.');
        }

        $presets = $this->presets($machine, $filaments, $options);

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
     * @param  list<string>|string  $filaments
     * @return array{machine: array<string, mixed>, process: array<string, mixed>, filament: array<string, mixed>, names: array{machine: string, process: string, filament: string}}
     */
    public function presets(string $machine, array|string $filaments, SliceOptions $options): array
    {
        $profiles = $this->profilesFor($machine);
        if ($profiles === null) {
            throw new SlicerException("{$this->name()} ei tunne printerit „{$machine}“.");
        }

        $process = $options->process !== null && in_array($options->process, $profiles->processesFor($machine), true)
            ? $options->process
            : $profiles->processFor($machine, $options->layerHeight);
        if ($process === null) {
            throw new SlicerException(sprintf('Printeril pole %.2f mm kihi profiili.', $options->layerHeight));
        }

        $filaments = array_values(array_filter((array) $filaments));
        $filament = $this->filamentFor($machine, $filaments);
        if ($filament === null) {
            throw new SlicerException('Filamendi profiili „'.implode('“ / „', $filaments)."“ ei leitud printerile {$machine}.");
        }

        $user = fn (array $preset, string $type, string $system) => array_replace($preset, [
            'name' => 'Printcraft '.$system,
            // Profiil on juba täielikult lahti kirjutatud. OrcaSlicer prooviks päritavat profiili
            // laadida oma kasutajakaustast ja ebaõnnestub, seega Orca puhul pärimist ei märgita.
            'inherits' => $this->engine === self::ORCA ? '' : $system,
            'from' => 'User',
            'type' => $type,
        ]);

        $machinePreset = $user($profiles->resolve('machine', $machine), 'machine', $machine);

        $processPreset = $user($profiles->resolve('process', $process), 'process', $process);
        $processPreset = array_replace($processPreset, $options->processOverrides(), [
            'compatible_printers' => [$machine],
            // Plaat on projekti seade, mitte profiili oma. Vaikimisi oleks Cool Plate, millele PETG/ASA ei sobi.
            'curr_bed_type' => $this->bedType,
        ]);

        $filamentPreset = $user($profiles->resolve('filament', $filament), 'filament', $filament);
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

            $process = Process::timeout($this->timeout)->env(['QT_QPA_PLATFORM' => 'offscreen'])->run($command);

            return $this->readResult($dir, $process->exitCode(), $process->errorOutput() ?: $process->output());
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /**
     * Bambu Studio kirjutab result.json (koos aja ja kaaluga). OrcaSlicer kirjutab selle ainult
     * Linuxis ja ilma ajata, seega loetakse vajadusel G-koodi päisest.
     */
    private function readResult(string $dir, ?int $exitCode, string $output): SliceResult
    {
        $json = null;
        $resultFile = $dir.DIRECTORY_SEPARATOR.'result.json';
        if (is_file($resultFile)) {
            $json = json_decode((string) file_get_contents($resultFile), true);
        }

        $code = is_array($json) ? (int) ($json['return_code'] ?? 0) : $this->normalizeExitCode($exitCode);
        if ($code !== 0) {
            $error = is_array($json) ? (string) ($json['error_string'] ?? '') : trim(Str::limit($output, 300));
            throw new SlicerException($this->message($code, $error), $code);
        }

        if (is_array($json)) {
            $result = SliceResult::fromResultJson($json);
            if ($result->plateCount() > 0 && $result->seconds() > 0) {
                return $result;
            }
        }

        $gcodes = glob($dir.DIRECTORY_SEPARATOR.'*.gcode') ?: [];
        natsort($gcodes);
        $plates = [];
        foreach ($gcodes as $gcode) {
            $stats = GcodeStats::fromFile($gcode);
            if ($stats !== null) {
                $plates[] = ['seconds' => $stats['seconds'], 'grams' => $stats['grams'], 'objects' => 0];
            }
        }

        if ($plates === []) {
            throw new SlicerException("{$this->name()} ei andnud tulemust. ".trim(Str::limit($output, 300)), $code);
        }

        return new SliceResult(array_values($plates), is_array($json) ? SliceResult::fromResultJson($json)->supportUsed : false);
    }

    /**
     * Windows annab negatiivse väljumiskoodi suure positiivse arvuna.
     */
    private function normalizeExitCode(?int $code): int
    {
        $code ??= 0;

        return $code > 2147483647 ? $code - 4294967296 : $code;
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
            -61 => 'Filament ei sobi valitud plaadiga ('.$this->bedType.'). Muuda plaati seadetes BAMBU_BED_TYPE.',
            default => "{$this->name()} viga {$code}".($error !== '' ? ': '.$error : ''),
        };
    }
}
