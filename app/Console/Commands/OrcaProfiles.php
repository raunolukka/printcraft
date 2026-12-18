<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Laeb OrcaSlicer'i tootjaprofiilid (Creality, Sovol, OrcaFilamentLibrary) JSON-kujul GitHubist.
 *
 * Uuemad OrcaSlicer'i versioonid hoiavad paigalduses profiile ainult kokkupakitud .opc vahemäluna,
 * mida rakendus lugeda ei saa. Käsurea slice'imiseks on vaja JSON-profiile, need tulevad samast
 * OrcaSlicer'i lähtekoodist.
 */
class OrcaProfiles extends Command
{
    protected $signature = 'printcraft:orca-profiles
        {--ref= : OrcaSlicer\'i versioon (git silt, näiteks v2.3.1). Tühi = uusim stabiilne}';

    protected $description = 'Lae OrcaSlicer\'i Creality ja Sovoli profiilid (JSON) slice\'imiseks';

    private const REPO = 'https://github.com/SoftFever/OrcaSlicer.git';

    public function handle(): int
    {
        $ref = $this->option('ref') ?: $this->latestTag();
        if (! $ref) {
            $this->error('OrcaSlicer\'i versioone ei saanud GitHubist lugeda.');

            return self::FAILURE;
        }

        $target = storage_path('app/slicer-profiles/orca');
        $temp = $target.'-laen';
        File::deleteDirectory($temp);

        $vendors = [...(array) config('printcraft.slicer.orca_vendors', ['Creality', 'Sovol']), 'OrcaFilamentLibrary'];
        $paths = [];
        foreach ($vendors as $vendor) {
            $paths[] = "/resources/profiles/{$vendor}.json";
            $paths[] = "/resources/profiles/{$vendor}/";
        }

        $this->line("Laen OrcaSlicer {$ref} profiilid: ".implode(', ', $vendors));

        $steps = [
            ['git', '-c', 'advice.detachedHead=false', 'clone', '--quiet', '--depth', '1', '--filter=blob:none', '--sparse', '--branch', $ref, self::REPO, $temp],
            ['git', '-C', $temp, 'sparse-checkout', 'set', '--no-cone', ...$paths],
        ];
        foreach ($steps as $command) {
            $result = Process::timeout(600)->run($command);
            if (! $result->successful()) {
                $this->error(trim($result->errorOutput() ?: $result->output()));
                File::deleteDirectory($temp);

                return self::FAILURE;
            }
        }

        File::deleteDirectory($target);
        File::ensureDirectoryExists(dirname($target));
        File::moveDirectory($temp.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'profiles', $target);
        File::deleteDirectory($temp);
        File::put($target.DIRECTORY_SEPARATOR.'VERSION', $ref.PHP_EOL);

        foreach ($vendors as $vendor) {
            $ok = is_file($target.DIRECTORY_SEPARATOR.$vendor.'.json');
            $this->line(sprintf('  %-20s %s', $vendor, $ok ? '<info>olemas</info>' : '<error>puudub</error>'));
        }
        $this->info("Valmis: {$target}");

        return self::SUCCESS;
    }

    private function latestTag(): ?string
    {
        $result = Process::timeout(60)->run(['git', 'ls-remote', '--tags', '--refs', self::REPO]);
        if (! $result->successful()) {
            return null;
        }

        preg_match_all('#refs/tags/(v\d+\.\d+\.\d+)$#m', $result->output(), $m);
        $tags = $m[1] ?? [];
        usort($tags, fn ($a, $b) => version_compare(ltrim($a, 'v'), ltrim($b, 'v')));

        return end($tags) ?: null;
    }
}
