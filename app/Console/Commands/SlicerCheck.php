<?php

namespace App\Console\Commands;

use App\Support\Slicer\SliceOptions;
use App\Support\Slicer\Slicer;
use App\Support\Slicer\SlicerException;
use Illuminate\Console\Command;

/**
 * Kontrollib, kas Bambu Studio ja OrcaSlicer ning nende profiilid on leitavad, ja soovi korral slice'ib proovifaili.
 *
 * php artisan printcraft:slicer
 * php artisan printcraft:slicer fail.stl --printer="Bambu Lab P2S 0.4 nozzle" --process="0.16mm High Quality @BBL P2S" --filament="Bambu PETG Matte" --walls=4 --infill=12 --supports
 * php artisan printcraft:slicer fail.stl --engine=orca --printer="Creality K2 Plus 0.4 nozzle" --filament="Generic PETG"
 */
class SlicerCheck extends Command
{
    protected $signature = 'printcraft:slicer
        {file? : STL-fail proovimiseks}
        {--engine=bambu : bambu või orca}
        {--printer=Bambu Lab H2S 0.4 nozzle}
        {--filament=Bambu PETG Basic}
        {--layer=0.20}
        {--process= : protsessiprofiil, näiteks "0.16mm High Quality @BBL P2S"}
        {--walls=4}
        {--infill=15}
        {--pattern= : täite muster (tühi = profiili järgi)}
        {--angle= : toe nurk (tühi = profiili järgi)}
        {--supports}
        {--copies=1}';

    protected $description = 'Kontrolli serveris slice\'imist (Bambu Studio ja OrcaSlicer)';

    public function handle(): int
    {
        foreach (Slicer::ENGINES as $engine => $label) {
            $slicer = Slicer::make($engine);
            $this->line("<comment>{$label}</comment>");
            $this->line('  Programm:  '.$slicer->executable().(is_file($slicer->executable()) ? '  <info>olemas</info>' : '  <error>EI LEITUD</error>'));
            foreach ($slicer->profileSets() as $profiles) {
                $this->line('  Profiilid: '.$profiles->dir().($profiles->available() ? '  <info>versioon '.$profiles->version().', printereid '.count($profiles->machines()).'</info>' : '  <error>EI LEITUD</error>'));
            }
        }

        $file = $this->argument('file');
        if (! $file) {
            return self::SUCCESS;
        }

        $slicer = Slicer::make((string) $this->option('engine'));
        if (! $slicer->available()) {
            $this->error("{$slicer->name()} pole kasutatav. Määra .env failis programmi ja profiilide tee.");

            return self::FAILURE;
        }

        $printer = (string) $this->option('printer');
        $options = SliceOptions::fromArray([
            'layer_height' => $this->option('layer'),
            'process' => $this->option('process'),
            'walls' => $this->option('walls'),
            'infill' => $this->option('infill'),
            'pattern' => $this->option('pattern'),
            'support_angle' => $this->option('angle'),
            'supports' => $this->option('supports'),
        ]);

        $started = microtime(true);
        try {
            $names = $slicer->presets($printer, (string) $this->option('filament'), $options)['names'];
            $this->line("Profiilid: {$names['machine']} / {$names['process']} / {$names['filament']}");
            $result = $slicer->slice([['path' => realpath($file) ?: $file, 'copies' => (int) $this->option('copies')]], $printer, (string) $this->option('filament'), $options);
        } catch (SlicerException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $seconds = (int) round($result->seconds());
        $this->info(sprintf(
            'Tulemus: %.2f g, %d h %d min, plaate %d%s (%.1f s)',
            $result->grams(), intdiv($seconds, 3600), (int) round(($seconds % 3600) / 60),
            $result->plateCount(), $result->supportUsed ? ', tugedega' : '',
            microtime(true) - $started,
        ));

        return self::SUCCESS;
    }
}
