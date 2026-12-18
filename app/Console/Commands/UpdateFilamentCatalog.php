<?php

namespace App\Console\Commands;

use App\Support\Stock\FilamentCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use ZipArchive;

/**
 * Uuendab tootjate värvide nimekirja SpoolmanDB-st (uued värvid ja tootjad).
 */
class UpdateFilamentCatalog extends Command
{
    protected $signature = 'printcraft:filamendid';

    protected $description = 'Uuenda tootjate filamentide ja värvitoonide nimekirja (SpoolmanDB)';

    public function handle(): int
    {
        $tmp = storage_path('app/private/spoolmandb-'.uniqid());
        $zip = "{$tmp}.zip";

        try {
            $this->info('Laen SpoolmanDB andmed GitHubist…');
            Http::timeout(60)->sink($zip)->get(FilamentCatalog::SOURCE_ZIP)->throw();

            $archive = new ZipArchive;
            if ($archive->open($zip) !== true) {
                return $this->fail('ZIP-faili ei saanud avada.');
            }
            File::ensureDirectoryExists($tmp);
            for ($i = 0; $i < $archive->numFiles; $i++) {
                $name = (string) $archive->getNameIndex($i);
                // ainult filaments/*.json, ilma alamkaustadeta
                if (preg_match('#^[^/]+/filaments/([A-Za-z0-9_.-]+\.json)$#', $name, $m)) {
                    file_put_contents("{$tmp}/{$m[1]}", (string) $archive->getFromIndex($i));
                }
            }
            $archive->close();

            $rows = FilamentCatalog::buildFromSources($tmp);
            FilamentCatalog::write($rows, 'github.com/Donkie/SpoolmanDB');
        } finally {
            File::deleteDirectory($tmp);
            File::delete($zip);
        }

        $makers = count(array_unique(array_column($rows, 0)));
        $this->info("Valmis: {$makers} tootjat, ".count($rows).' värvi.');

        return self::SUCCESS;
    }
}
