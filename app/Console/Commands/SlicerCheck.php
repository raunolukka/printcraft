<?php

namespace App\Console\Commands;

use App\Support\Slicer\BambuSlicer;
use App\Support\Slicer\SliceOptions;
use App\Support\Slicer\SlicerException;
use Illuminate\Console\Command;

/**
 * Kontrollib, kas Bambu Studio ja profiilid on leitavad, ja soovi korral slice'ib proovifaili.
 *
 * php artisan printcraft:slicer
 * php artisan printcraft:slicer fail.stl --printer="Bambu Lab P2S 0.4 nozzle" --filament="Bambu PETG Matte" --layer=0.16 --walls=4 --infill=12 --supports
 */
class SlicerCheck extends Command
{
    protected $signature = 'printcraft:slicer
        {file? : STL-fail proovimiseks}
        {--printer=Bambu Lab H2S 0.4 nozzle}
        {--filament=Bambu PETG Basic}
        {--layer=0.20}
        {--process= : Bambu protsessiprofiil, näiteks "0.16mm High Quality @BBL P2S"}
        {--angle= : toe nurk (tühi = profiili järgi)}
        {--walls=4}
        {--infill=15}
        {--pattern= : täite muster (tühi = profiili järgi)}
        {--supports}
        {--copies=1}';

    protected $description = 'Kontrolli serveris slice\'imist (Bambu Studio käsurida)';

    public function handle(): int
    {
        $slicer = BambuSlicer::fromConfig();
        $profiles = $slicer->profiles();

        $this->line('Bambu Studio: '.$slicer->executable().(is_file($slicer->executable()) ? '  <info>olemas</info>' : '  <error>EI LEITUD</error>'));
        $this->line('Profiilid:    '.$profiles->dir().($profiles->available() ? '  <info>versioon '.$profiles->version().'</info>' : '  <error>EI LEITUD</error>'));

        if (! $slicer->available()) {
            $this->warn('Määra .env failis BAMBU_STUDIO_PATH (ja vajadusel BAMBU_PROFILES_PATH).');

            return self::FAILURE;
        }

        $printer = (string) $this->option('printer');
        $this->line('Profiilid:    '.implode(', ', $profiles->processesFor($printer)));

        $file = $this->argument('file');
        if (! $file) {
            return self::SUCCESS;
        }

        $options = SliceOptions::fromArray([
            'layer_height' => $this->option('layer'),
            'process' => $this->option('process'),
            'support_angle' => $this->option('angle'),
            'walls' => $this->option('walls'),
            'infill' => $this->option('infill'),
            'pattern' => $this->option('pattern'),
            'supports' => $this->option('supports'),
        ]);

        $names = $slicer->presets($printer, (string) $this->option('filament'), $options)['names'];
        $this->line("Profiilid:    {$names['machine']} / {$names['process']} / {$names['filament']}");

        $started = microtime(true);
        try {
            $result = $slicer->slice([['path' => realpath($file) ?: $file, 'copies' => (int) $this->option('copies')]], $printer, (string) $this->option('filament'), $options);
        } catch (SlicerException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $seconds = (int) round($result->seconds());
        $this->info(sprintf(
            'Tulemus: %.2f g, %d h %d min, plaate %d, detaile %d%s (%.1f s)',
            $result->grams(), intdiv($seconds, 3600), intdiv($seconds % 3600, 60),
            $result->plateCount(), $result->objects(), $result->supportUsed ? ', tugedega' : '',
            microtime(true) - $started,
        ));

        return self::SUCCESS;
    }
}
