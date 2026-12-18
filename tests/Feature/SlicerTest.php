<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\PricingSetting;
use App\Models\Printer;
use App\Models\User;
use App\Support\Slicer\GcodeStats;
use App\Support\Slicer\SliceOptions;
use App\Support\Slicer\Slicer;
use App\Support\Slicer\SlicerException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class SlicerTest extends TestCase
{
    use RefreshDatabase;

    private const MACHINE = 'Test Printer 0.4 nozzle';

    /** @var list<array{command: list<string>, process: array<string, mixed>, clones: string}> */
    private array $runs = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'printcraft.slicer.profiles' => base_path('tests/Fixtures/slicer/profiles/BBL'),
            // Programmi asemel suvaline olemasolev fail: käivitamine on testides võltsitud
            'printcraft.slicer.bambu_studio' => base_path('artisan'),
            // OrcaSlicer: sama proovikaust ühe „tootjana“
            'printcraft.slicer.orca_slicer' => base_path('artisan'),
            'printcraft.slicer.orca_profiles' => base_path('tests/Fixtures/slicer/profiles'),
            'printcraft.slicer.orca_vendors' => ['BBL'],
        ]);
    }

    /**
     * Võltsib Bambu Studio käivituse: kirjutab result.json nagu päris programm.
     *
     * @param  callable(int): string  $resultFor  kloonide arv => fixture faili nimi
     */
    private function fakeSlicer(callable $resultFor): void
    {
        Process::fake(function (PendingProcess $process) use ($resultFor) {
            $command = $process->command;
            $dir = $command[array_search('--outputdir', $command, true) + 1];
            $clones = $command[array_search('--clone-objects', $command, true) + 1];
            $settings = explode(';', $command[array_search('--load-settings', $command, true) + 1]);

            $this->runs[] = [
                'command' => $command,
                'process' => json_decode(file_get_contents($settings[1]), true),
                'machine' => json_decode(file_get_contents($settings[0]), true),
                'clones' => $clones,
            ];

            copy(base_path('tests/Fixtures/slicer/'.$resultFor(array_sum(explode(',', $clones)))), $dir.'/result.json');

            return Process::result();
        });
    }

    public function test_profiles_resolve_inheritance_and_templates(): void
    {
        $profiles = Slicer::make()->profileSets()[0];

        $this->assertTrue($profiles->available());
        $this->assertSame([self::MACHINE], $profiles->machines());

        $machine = $profiles->resolve('machine', self::MACHINE);
        $this->assertSame('FFF', $machine['printer_technology']);
        $this->assertSame('G28 ; test start', $machine['machine_start_gcode']);

        $this->assertSame(['0.16', '0.20'], $profiles->layerHeightsFor(self::MACHINE));
        $this->assertSame('0.20mm Standard @Test', $profiles->processFor(self::MACHINE, 0.2));
        $this->assertSame('0.16mm High Quality @Test', $profiles->processFor(self::MACHINE, 0.16));
        $this->assertNull($profiles->processFor(self::MACHINE, 0.28));

        $this->assertSame('Bambu PETG Basic @Test', $profiles->filamentFor(self::MACHINE, 'Bambu PETG Basic'));
        $this->assertNull($profiles->filamentFor(self::MACHINE, 'Generic PLA'));
        $this->assertSame(['Bambu PETG Basic', 'Generic PETG', 'Generic PLA'], $profiles->filamentBases());
    }

    public function test_options_become_process_overrides(): void
    {
        $overrides = SliceOptions::fromArray([
            'walls' => '6', 'infill' => '100', 'pattern' => 'zig-zag', 'supports' => true,
            'support_angle' => '50', 'top_layers' => '', 'bottom_layers' => '5', 'fuzzy_skin' => false,
        ])->processOverrides();

        $this->assertSame('6', $overrides['wall_loops']);
        $this->assertSame('100%', $overrides['sparse_infill_density']);
        $this->assertSame('100%', $overrides['skin_infill_density']);
        $this->assertSame('zig-zag', $overrides['sparse_infill_pattern']);
        $this->assertSame('1', $overrides['enable_support']);
        $this->assertSame('normal(auto)', $overrides['support_type']);
        $this->assertSame('50', $overrides['support_threshold_angle']);
        $this->assertArrayNotHasKey('support_threshold_angle', (new SliceOptions)->processOverrides());
        $this->assertArrayNotHasKey('sparse_infill_pattern', (new SliceOptions)->processOverrides());
        $this->assertSame('5', $overrides['bottom_shell_layers']);
        $this->assertArrayNotHasKey('top_shell_layers', $overrides);
        $this->assertSame('back', $overrides['seam_position']);
        $this->assertSame('none', $overrides['fuzzy_skin']);
    }

    public function test_slicer_writes_presets_runs_bambu_and_reads_result(): void
    {
        $this->fakeSlicer(fn () => 'result_success.json');

        $result = Slicer::make()->slice(
            [['path' => base_path('tests/Fixtures/slicer/cube.stl'), 'copies' => 2]],
            self::MACHINE,
            'Bambu PETG Basic',
            SliceOptions::fromArray(['walls' => 4, 'infill' => 12, 'supports' => true]),
        );

        $this->assertSame(96.91, round($result->grams(), 2));
        $this->assertSame(13623, (int) round($result->seconds()));
        $this->assertSame(1, $result->plateCount());
        $this->assertTrue($result->supportUsed);

        $run = $this->runs[0];
        $this->assertSame('2', $run['clones']);
        $this->assertContains('--slice', $run['command']);
        $this->assertSame('User', $run['process']['from']);
        $this->assertSame('0.20mm Standard @Test', $run['process']['inherits']);
        $this->assertSame('4', $run['process']['wall_loops']);
        $this->assertSame('12%', $run['process']['sparse_infill_density']);
        $this->assertSame('back', $run['process']['seam_position']);
        $this->assertSame([self::MACHINE], $run['process']['compatible_printers']);
        $this->assertSame('Textured PEI Plate', $run['process']['curr_bed_type']);
        $this->assertContains('--curr-bed-type=Textured PEI Plate', $run['command']);
        $this->assertSame('G28 ; test start', $run['machine']['machine_start_gcode']);

        // Ajutised failid kustutatakse
        $this->assertSame([], glob(storage_path('app/private/slicing/*')) ?: []);
    }

    public function test_copies_that_do_not_fit_are_spread_over_plates(): void
    {
        // Kuni 3 koopiat mahub plaadile, rohkem ei mahu
        $this->fakeSlicer(fn (int $copies) => $copies > 3 ? 'result_too_big.json' : 'result_success.json');

        $result = Slicer::make()->slice(
            [['path' => base_path('tests/Fixtures/slicer/cube.stl'), 'copies' => 7]],
            self::MACHINE,
            'Bambu PETG Basic',
            new SliceOptions,
        );

        // 3 + 3 + 1: kaks täis plaati ja üks jääk
        $this->assertSame(3, $result->plateCount());
        $this->assertEqualsWithDelta(96.906 * 3, $result->grams(), 0.01);
    }

    public function test_model_that_never_fits_gives_clear_error(): void
    {
        $this->fakeSlicer(fn () => 'result_too_big.json');

        $this->expectException(SlicerException::class);
        $this->expectExceptionMessage('ei mahu');

        Slicer::make()->slice(
            [['path' => base_path('tests/Fixtures/slicer/cube.stl'), 'copies' => 1]],
            self::MACHINE,
            'Bambu PETG Basic',
            new SliceOptions,
        );
    }

    public function test_chosen_process_profile_is_used_when_it_fits_the_printer(): void
    {
        $slicer = Slicer::make();

        $names = $slicer->presets(self::MACHINE, 'Bambu PETG Basic', SliceOptions::fromArray(['process' => '0.16mm High Quality @Test']))['names'];
        $this->assertSame('0.16mm High Quality @Test', $names['process']);

        // Teise printeri profiil ei sobi: võetakse kihi järgi vaikimisi profiil
        $names = $slicer->presets(self::MACHINE, 'Bambu PETG Basic', SliceOptions::fromArray(['process' => '0.20mm Standard @Other']))['names'];
        $this->assertSame('0.20mm Standard @Test', $names['process']);
    }

    public function test_orca_reads_time_and_weight_from_gcode(): void
    {
        $gcode = "; HEADER_BLOCK_START\n; estimated printing time (normal mode) = 1d 2h 3m 4s\n; HEADER_BLOCK_END\nG28\n; total filament used [g] = 123.45\n";
        Process::fake(function (PendingProcess $process) use ($gcode) {
            $dir = $process->command[array_search('--outputdir', $process->command, true) + 1];
            file_put_contents($dir.'/plate_1.gcode', $gcode);

            return Process::result();
        });

        $result = Slicer::make(Slicer::ORCA)->slice(
            [['path' => base_path('tests/Fixtures/slicer/cube.stl'), 'copies' => 1]],
            self::MACHINE,
            ['', 'Generic PETG'],
            new SliceOptions,
        );

        $this->assertSame(123.45, $result->grams());
        $this->assertSame(93784.0, $result->seconds());
        $this->assertSame(1, $result->plateCount());
    }

    public function test_windows_exit_code_for_does_not_fit_is_understood(): void
    {
        // Windows annab -50 väljumiskoodina 4294967246; result.json-it OrcaSlicer Windowsis ei kirjuta
        Process::fake(fn () => Process::result(exitCode: 4294967246));

        $this->expectException(SlicerException::class);
        $this->expectExceptionMessage('ei mahu');

        Slicer::make(Slicer::ORCA)->slice([['path' => base_path('tests/Fixtures/slicer/cube.stl'), 'copies' => 1]], self::MACHINE, 'Generic PETG', new SliceOptions);
    }

    public function test_gcode_stats_formats(): void
    {
        $this->assertSame(['seconds' => 13622.0, 'grams' => 96.91], GcodeStats::fromText("; model printing time: 3h 40m 1s; total estimated time: 3h 47m 2s\n; total filament weight [g] : 96.91\n"));
        $this->assertSame(['seconds' => 62.0, 'grams' => 3.5], GcodeStats::fromText("; estimated printing time (normal mode) = 1m 2s\n; filament used [g] = 1.25, 2.25\n"));
        $this->assertNull(GcodeStats::fromText('G28'));
    }

    public function test_material_falls_back_to_generic_profile(): void
    {
        $material = new Material(['name' => 'PETG']);
        $this->assertSame(['Generic PETG'], $material->slicerFilaments());

        $material->slicer_filament = 'Bambu PETG Matte';
        $this->assertSame(['Bambu PETG Matte', 'Generic PETG'], $material->slicerFilaments());

        // Esimest pole printerile olemas: võetakse järgmine
        $this->assertSame('Generic PETG @Test', Slicer::make()->filamentFor(self::MACHINE, ['Bambu PETG Matte', 'Generic PETG']));
    }

    public function test_orca_uses_universal_library_filament(): void
    {
        $slicer = Slicer::make(Slicer::ORCA);

        $this->assertSame('Generic ASA @System', $slicer->filamentFor(self::MACHINE, ['Generic ASA']));

        $presets = $slicer->presets(self::MACHINE, 'Generic ASA', new SliceOptions);
        $this->assertSame(['ASA'], $presets['filament']['filament_type']);
        $this->assertSame([self::MACHINE], $presets['filament']['compatible_printers']);
        $this->assertSame('', $presets['machine']['inherits']);
        $this->assertSame('', $presets['process']['inherits']);
    }

    public function test_unknown_filament_is_reported(): void
    {
        $this->expectException(SlicerException::class);
        $this->expectExceptionMessage('Generic PLA');

        Slicer::make()->presets(self::MACHINE, 'Generic PLA', new SliceOptions);
    }

    public function test_calculator_slices_uploaded_model(): void
    {
        Storage::fake('local');
        $this->fakeSlicer(fn () => 'result_success.json');
        $this->actingAs(User::factory()->create());

        PricingSetting::current()->update(['labor_rate' => 35, 'setup_minutes' => 5]);
        $printer = Printer::create(['name' => 'Test', 'slicer_engine' => 'bambu', 'slicer_profile' => self::MACHINE, 'purchase_price' => 2000, 'lifetime_years' => 3, 'utilization_percent' => 50, 'power_watts' => 200]);
        $material = Material::create(['name' => 'PETG', 'price_per_kg' => 25, 'slicer_filament' => 'Bambu PETG Basic']);

        $component = Livewire::test('pages::calculator.index')
            ->set('printer_id', $printer->id)
            ->set('lines.0.material_id', $material->id)
            ->set('slicing.walls', '4')
            ->set('uploads', [UploadedFile::fake()->createWithContent('kinnitus.stl', file_get_contents(base_path('tests/Fixtures/slicer/cube.stl')))])
            ->call('sliceModels', [['name' => 'Kinnitus', 'copies' => 2]], true)
            ->assertHasNoErrors()
            ->assertReturned(true)
            ->assertSet('print_hours', '3')
            ->assertSet('print_minutes', '47')
            ->assertSet('plates', '1')
            ->assertSet('quantity', '2')
            ->assertSet('lines.0.grams', '96.91')
            ->assertSet('item_name', 'Kinnitus')
            ->assertSet('slice_result.grams', 96.91);

        $model = $component->get('slice_models')[0];
        Storage::disk('local')->assertExists("models/{$model['token']}/0.stl");

        // Uued seaded slice'itakse samast salvestatud failist
        $component->set('slicing.infill', '40')->call('reslice')->assertReturned(true);
        $this->assertCount(2, $this->runs);
        $this->assertSame('40%', $this->runs[1]['process']['sparse_infill_density']);

        // 3D-vaade saab salvestatud mudeli kätte
        $this->get(route('models.file', ['token' => $model['token'], 'file' => '0.stl']))->assertOk();
        $this->get('/mudelid/'.Str::uuid().'/0.stl')->assertNotFound();
        $this->get('/mudelid/../../.env/0.stl')->assertNotFound();
    }

    public function test_calculator_explains_missing_bambu_profile(): void
    {
        $this->actingAs(User::factory()->create());
        $printer = Printer::create(['name' => 'Creality K2 Plus', 'purchase_price' => 1500, 'lifetime_years' => 3, 'utilization_percent' => 50, 'power_watts' => 300]);
        $material = Material::create(['name' => 'PETG', 'price_per_kg' => 25, 'slicer_filament' => 'Bambu PETG Basic']);

        Livewire::test('pages::calculator.index')
            ->set('printer_id', $printer->id)
            ->set('lines.0.material_id', $material->id)
            ->set('slice_models', [['token' => (string) Str::uuid(), 'file' => '0.stl', 'name' => 'x', 'copies' => 1]])
            ->call('reslice')
            ->assertHasErrors(['slicing']);
    }

    public function test_server_without_slicer_only_reads_sliced_files(): void
    {
        config(['printcraft.slicer.enabled' => false]);
        Storage::fake('local');
        $this->actingAs(User::factory()->create());

        $this->get(route('calculator.index'))
            ->assertOk()
            ->assertDontSee('Kliendi mudel')
            ->assertSee('Viilutatud 3MF-fail');

        Livewire::test('pages::calculator.index')
            ->set('uploads', [UploadedFile::fake()->createWithContent('kinnitus.stl', file_get_contents(base_path('tests/Fixtures/slicer/cube.stl')))])
            ->call('sliceModels', [['name' => 'Kinnitus', 'copies' => 1]], true)
            ->assertHasErrors(['slicing'])
            ->assertReturned(false);

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([], $this->runs);
    }

    public function test_model_file_needs_login(): void
    {
        $this->get('/mudelid/'.Str::uuid().'/0.stl')->assertRedirect(route('login'));
    }
}
