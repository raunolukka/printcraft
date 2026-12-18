<?php

namespace App\Console\Commands;

use App\Models\PricingSetting;
use App\Models\Printer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Printerite ja hinnaparameetrite siire arvutist serverisse.
 * Filamente, kliente ja tellimusi ei viida: server alustab neist puhtalt.
 */
class TransferData extends Command
{
    protected $signature = 'printcraft:siire
        {suund : eksport või import}
        {fail? : JSON-fail (vaikimisi storage/app/private/siire.json)}';

    protected $description = 'Ekspordi või impordi printerid ja hinnaparameetrid';

    public function handle(): int
    {
        $file = $this->argument('fail') ?: storage_path('app/private/siire.json');

        return match ($this->argument('suund')) {
            'eksport' => $this->export($file),
            'import' => $this->import($file),
            default => $this->fail('Suund peab olema eksport või import.'),
        };
    }

    private function export(string $file): int
    {
        $printers = Printer::query()->orderBy('id')->get()
            ->map(fn (Printer $p) => $p->only($p->getFillable()))
            ->values();
        $setting = PricingSetting::current();

        file_put_contents($file, json_encode([
            'version' => 1,
            'printers' => $printers,
            'pricing' => $setting->only($setting->getFillable()),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $this->info("Eksportisin {$printers->count()} printerit ja hinnaparameetrid: {$file}");

        return self::SUCCESS;
    }

    private function import(string $file): int
    {
        if (! is_file($file)) {
            return $this->fail("Faili ei leitud: {$file}");
        }

        $data = json_decode((string) file_get_contents($file), true);
        if (! is_array($data) || ($data['version'] ?? null) !== 1 || ! is_array($data['printers'] ?? null)) {
            return $this->fail('Fail ei ole Printcrafti siirdefail.');
        }

        $fillable = (new Printer)->getFillable();

        DB::transaction(function () use ($data, $fillable) {
            foreach ($data['printers'] as $row) {
                $row = array_intersect_key((array) $row, array_flip($fillable));
                if (blank($row['name'] ?? null)) {
                    continue;
                }
                Printer::updateOrCreate(['name' => $row['name']], $row);
            }

            if (is_array($data['pricing'] ?? null)) {
                $setting = PricingSetting::current();
                $setting->update(array_intersect_key($data['pricing'], array_flip($setting->getFillable())));
            }
        });

        $this->info('Importisin '.count($data['printers']).' printerit ja hinnaparameetrid.');

        return self::SUCCESS;
    }
}
