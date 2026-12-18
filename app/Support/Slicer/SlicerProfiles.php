<?php

namespace App\Support\Slicer;

use RuntimeException;

/**
 * Ühe tootja süsteemiprofiilid Bambu Studio või OrcaSlicer'i kaustas
 * (näiteks resources/profiles/BBL või resources/profiles/Creality).
 *
 * Profiilid pärivad üksteiselt ("inherits"), printeri G-koodid võivad olla eraldi
 * "<printer> template <võti>" failides. Siin pannakse need kokku täielikuks profiiliks,
 * nagu programm seda ise teeb. OrcaSlicer'i tootjad pärivad osa filamente ühisest
 * OrcaFilamentLibrary kaustast, see antakse kaasa $libraries kaudu.
 */
class SlicerProfiles
{
    private const TYPES = ['machine', 'process', 'filament'];

    /** @var array<string, array<string, string>>|null tüüp => nimi => suhteline tee */
    private ?array $paths = null;

    /** @var array<string, array<string, mixed>> */
    private array $loaded = [];

    /** @var array<string, list<array{name: string, compatible: list<string>}>> */
    private array $instantiable = [];

    /**
     * @param  list<SlicerProfiles>  $libraries  kaustad, kust otsitakse puuduvaid päritud profiile
     */
    public function __construct(
        private readonly string $dir,
        private readonly array $libraries = [],
    ) {}

    public function dir(): string
    {
        return $this->dir;
    }

    public function available(): bool
    {
        return is_file($this->indexFile());
    }

    public function version(): ?string
    {
        if (! $this->available()) {
            return null;
        }

        return json_decode((string) file_get_contents($this->indexFile()), true)['version'] ?? null;
    }

    public function has(string $type, string $name): bool
    {
        return isset($this->paths()[$type][$name]);
    }

    /**
     * Täielik profiil koos kõigi päritud väärtustega.
     *
     * @return array<string, mixed>
     */
    public function resolve(string $type, string $name): array
    {
        if (! $this->has($type, $name)) {
            foreach ($this->libraries as $library) {
                if ($library->available() && $library->has($type, $name)) {
                    return $library->resolve($type, $name);
                }
            }
        }

        $preset = $this->load($type, $name);
        $parent = $preset['inherits'] ?? '';
        $resolved = $parent !== '' ? $this->resolve($type, $parent) : [];
        $resolved = array_replace($resolved, $preset);

        if ($type === 'machine') {
            foreach ($this->paths()['machine'] as $other => $path) {
                if (str_starts_with($other, $name.' template ')) {
                    $template = $this->load('machine', $other);
                    unset($template['name'], $template['instantiation'], $template['inherits'], $template['from'], $template['type']);
                    $resolved = array_replace($resolved, $template);
                }
            }
        }

        return $resolved;
    }

    /**
     * Valitavad printerid (näiteks "Bambu Lab H2S 0.4 nozzle").
     *
     * @return list<string>
     */
    public function machines(): array
    {
        $names = array_column($this->instantiable('machine'), 'name');
        sort($names, SORT_NATURAL);

        return $names;
    }

    /**
     * Printeriga ühilduvad protsessiprofiilid, õhemast kihist paksemani.
     *
     * @return list<string>
     */
    public function processesFor(string $machine): array
    {
        $names = [];
        foreach ($this->instantiable('process') as $preset) {
            if (in_array($machine, $preset['compatible'], true)) {
                $names[] = $preset['name'];
            }
        }
        sort($names, SORT_NATURAL);

        return $names;
    }

    /**
     * Protsess antud kihi kõrgusega. Eelistab "Standard" profiili, siis "High Quality".
     */
    public function processFor(string $machine, float $layerHeight): ?string
    {
        $prefix = sprintf('%.2fmm ', $layerHeight);
        $candidates = array_values(array_filter($this->processesFor($machine), fn ($name) => str_starts_with($name, $prefix)));

        foreach (['Standard', 'High Quality', 'Balanced Quality', 'Optimal'] as $preferred) {
            foreach ($candidates as $name) {
                if (str_starts_with($name, $prefix.$preferred.' @')) {
                    return $name;
                }
            }
        }

        return $candidates[0] ?? null;
    }

    /**
     * Kihi kõrgused, mille jaoks printeril on profiil.
     *
     * @return list<string>
     */
    public function layerHeightsFor(string $machine): array
    {
        $heights = [];
        foreach ($this->processesFor($machine) as $name) {
            if (preg_match('/^(\d+\.\d+)mm /', $name, $m)) {
                $heights[$m[1]] = true;
            }
        }
        $heights = array_keys($heights);
        sort($heights, SORT_NUMERIC);

        return array_map('strval', $heights);
    }

    /**
     * Filamendi profiil printerile, nime alguse järgi (näiteks "Bambu PETG Matte").
     */
    public function filamentFor(string $machine, string $base): ?string
    {
        $matches = [];
        foreach ($this->instantiable('filament') as $preset) {
            if (str_starts_with($preset['name'], $base.' @') && in_array($machine, $preset['compatible'], true)) {
                $matches[] = $preset['name'];
            }
        }
        // Lühim nimi on tavaline 0,4 mm düüsi profiil
        usort($matches, fn ($a, $b) => strlen($a) <=> strlen($b));

        if ($matches === []) {
            // OrcaSlicer'i ühine filamendikogu: tühi ühilduvuse loend tähendab „kõigile printeritele“
            foreach ($this->libraries as $library) {
                if ($library->available() && ($found = $library->universalFilament($base))) {
                    return $found;
                }
            }
        }

        return $matches[0] ?? null;
    }

    /**
     * Filament, mis sobib igale printerile (ühilduvuse loend on tühi).
     */
    public function universalFilament(string $base): ?string
    {
        foreach ($this->instantiable('filament') as $preset) {
            if (str_starts_with($preset['name'], $base.' @') && $preset['compatible'] === []) {
                return $preset['name'];
            }
        }

        return null;
    }

    /**
     * Kõik filamentide põhinimed materjali valikuks (näiteks "Bambu ASA", "Generic PETG").
     *
     * @return list<string>
     */
    public function filamentBases(): array
    {
        $bases = [];
        foreach ($this->instantiable('filament') as $preset) {
            $base = trim(explode(' @', $preset['name'])[0]);
            if ($base !== '') {
                $bases[$base] = true;
            }
        }
        $bases = array_keys($bases);
        sort($bases, SORT_NATURAL | SORT_FLAG_CASE);

        return $bases;
    }

    /**
     * @return list<array{name: string, compatible: list<string>}>
     */
    private function instantiable(string $type): array
    {
        if (isset($this->instantiable[$type])) {
            return $this->instantiable[$type];
        }

        $cacheFile = $this->cacheFile($type);
        if ($cacheFile && is_file($cacheFile)) {
            $cached = json_decode((string) file_get_contents($cacheFile), true);
            if (is_array($cached)) {
                return $this->instantiable[$type] = $cached;
            }
        }

        $list = [];
        foreach (array_keys($this->paths()[$type] ?? []) as $name) {
            $preset = $this->load($type, $name);
            if (($preset['instantiation'] ?? 'false') !== 'true') {
                continue;
            }
            $compatible = $preset['compatible_printers'] ?? null;
            if ($compatible === null && $type !== 'machine') {
                $compatible = $this->resolve($type, $name)['compatible_printers'] ?? [];
            }
            $list[] = ['name' => $name, 'compatible' => array_values((array) ($compatible ?? []))];
        }

        if ($cacheFile) {
            @mkdir(dirname($cacheFile), 0775, true);
            @file_put_contents($cacheFile, json_encode($list));
        }

        return $this->instantiable[$type] = $list;
    }

    /**
     * @return array<string, mixed>
     */
    private function load(string $type, string $name): array
    {
        $key = $type.'/'.$name;
        if (isset($this->loaded[$key])) {
            return $this->loaded[$key];
        }

        $relative = $this->paths()[$type][$name] ?? null;
        if ($relative === null) {
            throw new RuntimeException("Profiili ei leitud: {$type} \"{$name}\"");
        }

        $data = json_decode((string) file_get_contents($this->dir.DIRECTORY_SEPARATOR.$relative), true);
        if (! is_array($data)) {
            throw new RuntimeException("Profiili ei saanud lugeda: {$relative}");
        }

        return $this->loaded[$key] = $data;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function paths(): array
    {
        if ($this->paths !== null) {
            return $this->paths;
        }

        if (! $this->available()) {
            throw new RuntimeException("Profiile ei leitud kaustast {$this->dir}");
        }

        $index = json_decode((string) file_get_contents($this->indexFile()), true);
        $paths = [];
        foreach (self::TYPES as $type) {
            foreach ($index[$type.'_list'] ?? [] as $entry) {
                $paths[$type][$entry['name']] = $entry['sub_path'];
            }
        }

        return $this->paths = $paths;
    }

    private function indexFile(): string
    {
        return dirname($this->dir).DIRECTORY_SEPARATOR.basename($this->dir).'.json';
    }

    private function cacheFile(string $type): ?string
    {
        if (! function_exists('storage_path') || ! function_exists('app') || ! app()->bound('path.storage') || ! $this->available()) {
            return null;
        }

        $key = md5($this->dir.'|'.filemtime($this->indexFile()).'|'.$this->version());

        return storage_path("framework/cache/slicer/{$key}-{$type}.json");
    }
}
