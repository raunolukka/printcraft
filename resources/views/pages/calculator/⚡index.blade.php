<?php

use App\Models\Material;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PricingSetting;
use App\Models\Printer;
use App\Support\Format;
use App\Support\Pricing\PriceCalculator;
use App\Support\Slicer\Slicer;
use App\Support\Slicer\SliceOptions;
use App\Support\Slicer\SlicerException;
use App\Support\ThreeMf\SliceInfo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Kalkulaator')] class extends Component {
    use WithFileUploads;

    public ?int $printer_id = null;

    /** @var list<array{material_id: int|null, grams: string, label: string, color: string}> */
    public array $lines = [];

    public string $plates = '1';
    public string $print_hours = '0';
    public string $print_minutes = '0';
    public string $setup_minutes = '5';
    public string $post_minutes = '0';
    public string $modeling_hours = '0';
    public string $extras = '0';
    public string $packaging = '0';
    public string $shipping = '0';
    public string $quantity = '1';

    /** Mitu prinditavat detaili on ühes kliendile müüdavas tükis (komplektis). */
    public string $parts_per_unit = '1';
    public int $margin = 50;
    public string $custom_price = '';

    /** @var array{file: string, printer_model: string|null, plates: list<array{index: int, seconds: int, grams: float, objects: int}>}|null */
    public ?array $import = null;

    /** Tellimus, millele tulemus salvestatakse */
    #[Url(as: 'tellimus')]
    public ?int $order_id = null;

    /** Olemasolev detail, mida arvutatakse uuesti */
    #[Url(as: 'detail')]
    public ?int $item_id = null;

    public string $item_name = '';

    /** Brauseris pööratud mudelid (STL), üleslaadimise ajal */
    public array $uploads = [];

    /** @var list<array{token: string, file: string, name: string, copies: int}> serverisse salvestatud mudelid */
    public array $slice_models = [];

    /** Slice'imise seaded (vt SliceOptions) */
    public array $slicing = [
        'layer_height' => '0.20',
        'process' => '',
        'walls' => '4',
        'infill' => '15',
        'pattern' => '',
        'top_layers' => '',
        'bottom_layers' => '',
        'supports' => false,
        'support_type' => 'normal(auto)',
        'support_angle' => '',
        'seam' => 'back',
        'fuzzy_skin' => false,
    ];

    /** Viimase slice'i tulemus */
    public ?array $slice_result = null;

    /** Sisendid, mis salvestatakse detaili juurde ja taastatakse „Arvuta uuesti“ korral */
    private const INPUTS = [
        'printer_id', 'lines', 'plates', 'print_hours', 'print_minutes', 'setup_minutes', 'post_minutes',
        'modeling_hours', 'extras', 'packaging', 'shipping', 'quantity', 'parts_per_unit', 'margin', 'custom_price', 'import',
        'slice_models', 'slicing', 'slice_result',
    ];

    public function mount(): void
    {
        $this->setup_minutes = $this->number((float) $this->setting->setup_minutes);
        $this->printer_id = $this->printers->first()?->id;
        $this->lines = [$this->emptyLine()];

        if ($this->item_id) {
            $item = OrderItem::find($this->item_id);

            if ($item === null) {
                $this->item_id = null;
            } else {
                $this->order_id = $item->order_id;
                $this->item_name = $item->name;
                $this->restoreInputs($item->calculation['inputs'] ?? []);
            }
        }

        if ($this->order_id && ! Order::whereKey($this->order_id)->exists()) {
            $this->order_id = null;
        }
    }

    #[Computed]
    public function openOrders()
    {
        return Order::query()
            ->with('customer')
            ->where(fn ($q) => $q->open()->orWhere('id', $this->order_id))
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();
    }

    /**
     * Salvestab arvutuse tellimuse detailiks koos sisendite ja tolle hetke hindadega.
     */
    public function saveToOrder(): void
    {
        $this->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'item_name' => ['required', 'string', 'max:200'],
        ], attributes: ['order_id' => 'tellimus', 'item_name' => 'detaili nimetus']);

        $r = $this->result;
        $materials = $this->materials->keyBy('id');
        $order = Order::findOrFail($this->order_id);

        $inputs = [];
        foreach (self::INPUTS as $field) {
            $inputs[$field] = $this->{$field};
        }

        $data = [
            'name' => $this->item_name,
            'quantity' => $r['quantity'],
            'parts_per_unit' => max(1, min(1000, (int) $this->toFloat($this->parts_per_unit))),
            'printer_id' => $this->printer?->id,
            'materials' => collect($this->lines)
                ->map(fn ($line) => $materials->get($line['material_id'])?->name)
                ->filter()->unique()->join(', ') ?: null,
            'cost' => round($r['total_cost'], 2),
            'total_price' => round($r['final_price'], 2),
            'print_minutes' => (int) round($r['print_hours'] * 60),
            'plates' => (int) $this->toFloat($this->plates),
            'grams' => round($r['grams'], 2),
            'calculation' => [
                'version' => 1,
                'inputs' => $inputs,
                'rates' => [
                    'labor_rate' => (float) $this->setting->labor_rate,
                    'modeling_rate' => (float) ($this->setting->modeling_rate ?? 0),
                    'waste_factor' => (float) $this->setting->waste_factor,
                    'printer_rate' => $r['printer_rate'],
                    'materials' => collect($this->lines)
                        ->mapWithKeys(fn ($line) => [(string) $line['material_id'] => $materials->get($line['material_id'])?->effectivePricePerKg($this->pricedMaterials)])
                        ->all(),
                ],
                'result' => collect($r)->except(['warnings'])->all(),
            ],
        ];

        $item = $this->item_id ? $order->items()->whereKey($this->item_id)->first() : null;

        if ($item) {
            $item->update($data);
        } else {
            $order->items()->create([...$data, 'sort' => (int) $order->items()->max('sort') + 1]);
        }

        session()->flash('status', $item ? 'Detail uuendatud.' : 'Detail lisatud.');
        $this->redirectRoute('orders.show', $order, navigate: true);
    }

    #[Computed]
    public function setting(): PricingSetting
    {
        return PricingSetting::current();
    }

    #[Computed]
    public function printers()
    {
        return Printer::active()->orderBy('name')->get();
    }

    #[Computed]
    public function materials()
    {
        return Material::active()->orderByRaw('coalesce(type, name)')->orderBy('name')->get();
    }

    /** Hinnaga tooted hinnangu jaoks (ka kasutusest väljas olevad). */
    #[Computed]
    public function pricedMaterials()
    {
        return Material::query()->whereNotNull('price_per_kg')->get(['id', 'brand', 'type', 'name', 'price_per_kg']);
    }

    /**
     * Valitud printeri slicer (Bambu Studio või OrcaSlicer), kui see on paigaldatud ja tunneb printerit.
     */
    #[Computed]
    public function printerSlicer(): ?Slicer
    {
        $slicer = $this->printer?->slicer();

        return $slicer && $slicer->available() && $slicer->profilesFor($this->printer->slicer_profile) ? $slicer : null;
    }

    /**
     * Valitud printeri protsessiprofiilid (kiht ja kvaliteet).
     *
     * @return list<string>
     */
    #[Computed]
    public function processProfiles(): array
    {
        return $this->printerSlicer?->processesFor($this->printer->slicer_profile) ?? [];
    }

    /** Printeri vahetamisel vali sama kihi ja kvaliteediga profiil uuelt printerilt. */
    public function updatedPrinterId(): void
    {
        $current = (string) ($this->slicing['process'] ?? '');
        if ($current === '' || in_array($current, $this->processProfiles, true)) {
            return;
        }

        $prefix = explode(' @', $current)[0].' @';
        $this->slicing['process'] = collect($this->processProfiles)->first(fn ($name) => str_starts_with($name, $prefix)) ?? '';
    }

    /**
     * Brauseri 3D-vaatele: salvestatud mudelid allalaadimise aadressiga.
     *
     * @return list<array{url: string, name: string, copies: int}>
     */
    public function storedModels(): array
    {
        return array_map(fn (array $m) => [
            'url' => route('models.file', ['token' => $m['token'], 'file' => $m['file']]),
            'name' => $m['name'],
            'copies' => (int) $m['copies'],
        ], $this->slice_models);
    }

    /**
     * Slice'ib mudelid serveris. Brauser on enne pööratud mudelid üles laadinud (uploads.N),
     * või kasutatakse juba salvestatud mudeleid uute seadete või kogustega.
     *
     * @param  list<array{name?: string, copies?: int|string}>  $meta
     */
    public function sliceModels(array $meta, bool $uploaded): bool
    {
        $this->resetErrorBag('slicing');

        if (! config('printcraft.slicer.enabled')) {
            $this->addError('slicing', 'Selles serveris slice\'imist pole. Viiluta fail oma arvutis ja lisa viilutatud 3MF-fail.');

            return false;
        }

        if ($uploaded) {
            $this->validate([
                'uploads' => ['required', 'array', 'min:1', 'max:20'],
                'uploads.*' => ['file', 'max:307200'],
            ], [], ['uploads.*' => 'mudel']);

            $token = (string) Str::uuid();
            $models = [];
            foreach (array_values($this->uploads) as $i => $upload) {
                if (! str_ends_with(strtolower($upload->getClientOriginalName()), '.stl')) {
                    $this->addError('slicing', 'Serverisse saab saata ainult STL-faile.');

                    return false;
                }
                $file = "{$i}.stl";
                $upload->storeAs("models/{$token}", $file, 'local');
                $models[] = ['token' => $token, 'file' => $file, 'name' => '', 'copies' => 1];
            }
            $this->slice_models = $models;
            $this->uploads = [];
        }

        if (count($meta) !== count($this->slice_models) || $this->slice_models === []) {
            $this->addError('slicing', 'Mudeleid pole serveris. Lisa mudel uuesti.');

            return false;
        }

        foreach ($this->slice_models as $i => $model) {
            $this->slice_models[$i]['name'] = mb_substr(trim((string) ($meta[$i]['name'] ?? '')) ?: 'Mudel '.($i + 1), 0, 150);
            $this->slice_models[$i]['copies'] = max(1, min(500, (int) ($meta[$i]['copies'] ?? 1)));
        }

        return $this->runSlice();
    }

    /** Slice'ib salvestatud mudelid uuesti (näiteks pärast seadete muutmist). */
    public function reslice(): bool
    {
        $this->resetErrorBag('slicing');

        if (! config('printcraft.slicer.enabled')) {
            $this->addError('slicing', 'Selles serveris slice\'imist pole. Viiluta fail oma arvutis ja lisa viilutatud 3MF-fail.');

            return false;
        }

        return $this->slice_models !== [] && $this->runSlice();
    }

    public function forgetModel(int $index): void
    {
        if (isset($this->slice_models[$index])) {
            array_splice($this->slice_models, $index, 1);
        }
        if ($this->slice_models === []) {
            $this->slice_result = null;
        }
    }

    private function runSlice(): bool
    {
        $printer = $this->printer;
        $material = $this->materials->firstWhere('id', $this->lines[0]['material_id'] ?? null);

        $problem = match (true) {
            $printer === null => 'Vali printer.',
            ! $printer->slicer_profile => "Printeril {$printer->name} pole slicer'i profiili. Lisa see printerite lehel.",
            $material === null => 'Vali esimesele filamendireale materjal.',
            default => null,
        };
        if ($problem) {
            $this->addError('slicing', $problem);

            return false;
        }

        $this->validate([
            'slicing.process' => ['nullable', 'string', 'max:150'],
            'slicing.walls' => ['required', 'integer', 'between:1,20'],
            'slicing.infill' => ['required', 'integer', 'between:0,100'],
            'slicing.top_layers' => ['nullable', 'integer', 'between:0,50'],
            'slicing.bottom_layers' => ['nullable', 'integer', 'between:0,50'],
            'slicing.support_angle' => ['nullable', 'integer', 'between:0,90'],
        ], [], [
            'slicing.process' => 'profiil', 'slicing.walls' => 'seinte arv', 'slicing.infill' => 'täide',
            'slicing.top_layers' => 'ülemised kihid', 'slicing.bottom_layers' => 'alumised kihid', 'slicing.support_angle' => 'toe nurk',
        ]);

        $models = [];
        foreach ($this->slice_models as $model) {
            $path = $this->modelPath($model);
            if ($path === null) {
                $this->addError('slicing', 'Mudeli faili ei leitud. Lisa mudel uuesti.');

                return false;
            }
            $models[] = ['path' => $path, 'copies' => (int) $model['copies']];
        }

        $options = SliceOptions::fromArray($this->slicing);
        $slicer = $printer->slicer();

        if (! $slicer->available()) {
            $this->addError('slicing', "{$slicer->name()} programmi ei leitud. Kontrolli seadeid käsuga php artisan printcraft:slicer.");

            return false;
        }

        try {
            $names = $slicer->presets($printer->slicer_profile, $material->slicerFilaments(), $options)['names'];
            $result = $slicer->slice($models, $printer->slicer_profile, $material->slicerFilaments(), $options);
        } catch (SlicerException $e) {
            $this->addError('slicing', $e->getMessage());

            return false;
        } catch (\RuntimeException $e) {
            report($e);
            $this->addError('slicing', $e->getMessage());

            return false;
        }

        $seconds = (int) round($result->seconds());
        $this->plates = (string) $result->plateCount();
        $this->print_hours = (string) intdiv($seconds, 3600);
        $this->print_minutes = (string) (int) round(($seconds % 3600) / 60);
        $this->quantity = (string) array_sum(array_column($this->slice_models, 'copies'));
        $this->lines = [[
            'material_id' => $material->id,
            'grams' => $this->number($result->grams()),
            'label' => '',
            'color' => '',
        ]];
        $this->import = null;
        $this->slice_result = [
            ...$result->toArray(),
            'objects' => $result->objects() ?: (int) $this->quantity,
            'engine' => $slicer->name(),
            'profiles' => $names,
            'options' => $options->toArray(),
        ];

        if ($this->item_name === '') {
            $this->item_name = mb_substr(preg_replace('/[_\s]+/', ' ', $this->slice_models[0]['name']), 0, 200);
        }

        return true;
    }

    /**
     * Salvestatud mudeli täielik tee või null, kui see pole lubatud või puudub.
     *
     * @param  array<string, mixed>  $model
     */
    private function modelPath(array $model): ?string
    {
        $token = (string) ($model['token'] ?? '');
        $file = (string) ($model['file'] ?? '');

        if (! Str::isUuid($token) || ! preg_match('/^\d{1,2}\.stl$/', $file)) {
            return null;
        }

        $disk = Storage::disk('local');

        return $disk->exists("models/{$token}/{$file}") ? $disk->path("models/{$token}/{$file}") : null;
    }

    /**
     * Failis olevad detailid: „set“ = kliendile 1 komplekt, „pieces“ = iga detail on eraldi tükk.
     */
    public function importAs(string $mode, ?int $objects = null): void
    {
        $objects ??= max(1, (int) collect($this->import['plates'] ?? [])->sum('objects'));

        if ($mode === 'pieces') {
            $this->quantity = (string) $objects;
            $this->parts_per_unit = '1';
        } else {
            $this->quantity = '1';
            $this->parts_per_unit = (string) $objects;
        }
    }

    public function importSlice(string $sliceInfo, ?string $printerModel, string $fileName): void
    {
        $this->resetErrorBag('import');
        $this->slice_result = null;

        try {
            $slice = SliceInfo::parse($sliceInfo);
        } catch (\InvalidArgumentException $e) {
            $this->addError('import', $e->getMessage());

            return;
        }

        $seconds = $slice->totalSeconds();
        $this->plates = (string) $slice->plateCount();
        $this->print_hours = (string) intdiv($seconds, 3600);
        $this->print_minutes = (string) (int) round(($seconds % 3600) / 60);
        // Iga plaadi peal üks detail (nt korpus ja kaas eri plaatidel) = kliendile üks komplekt.
        // Mitu detaili plaadil = eraldi tükid. Kasutaja saab valikut kohe faili all muuta.
        $objects = max(1, $slice->totalObjects());
        $this->importAs($objects <= $slice->plateCount() ? 'set' : 'pieces', $objects);

        $this->lines = array_map(fn (array $filament) => [
            'material_id' => $this->matchMaterial($filament['type'], $filament['color']),
            'grams' => $this->number($filament['grams']),
            'label' => $filament['type'],
            'color' => preg_match('/^#[0-9a-f]{6}([0-9a-f]{2})?$/i', $filament['color']) ? substr($filament['color'], 0, 7) : '',
        ], $slice->filamentTotals()) ?: [$this->emptyLine()];

        $printerModel = $printerModel !== null ? mb_substr(trim($printerModel), 0, 100) : null;
        if ($printerModel && ($printer = $this->matchPrinter($printerModel))) {
            $this->printer_id = $printer->id;
        }

        $this->import = [
            'file' => mb_substr(basename($fileName), 0, 150),
            'printer_model' => $printerModel,
            'plates' => array_map(fn (array $plate) => [
                'index' => $plate['index'],
                'seconds' => $plate['seconds'],
                'grams' => $plate['grams'],
                'objects' => $plate['objects'],
            ], $slice->plates),
        ];

        if ($this->item_name === '') {
            $name = preg_replace('/(\.gcode)?\.3mf$/i', '', $this->import['file']);
            $this->item_name = mb_substr(trim(preg_replace('/[_\s]+/', ' ', $name)), 0, 200);
        }
    }

    /**
     * @param  array<string, mixed>  $inputs
     */
    private function restoreInputs(array $inputs): void
    {
        foreach (self::INPUTS as $field) {
            if (! array_key_exists($field, $inputs)) {
                continue;
            }

            $value = $inputs[$field];
            $this->{$field} = match ($field) {
                'printer_id' => $value === null ? null : (int) $value,
                'margin' => in_array((int) $value, PriceCalculator::MARGINS, true) ? (int) $value : 50,
                'lines' => is_array($value) && $value ? array_values(array_map(fn ($line) => [
                    'material_id' => isset($line['material_id']) ? (int) $line['material_id'] : null,
                    'grams' => (string) ($line['grams'] ?? '0'),
                    'label' => (string) ($line['label'] ?? ''),
                    'color' => (string) ($line['color'] ?? ''),
                ], $value)) : [$this->emptyLine()],
                'import', 'slice_result' => is_array($value) ? $value : null,
                'slice_models' => is_array($value) ? array_values(array_filter($value, fn ($m) => is_array($m) && $this->modelPath($m) !== null)) : [],
                'slicing' => is_array($value) ? array_replace($this->slicing, array_intersect_key($value, $this->slicing)) : $this->slicing,
                default => (string) $value,
            };
        }
    }

    public function clearImport(): void
    {
        $this->import = null;
        $this->resetErrorBag('import');
    }

    public function addLine(): void
    {
        $this->lines[] = $this->emptyLine();
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines) ?: [$this->emptyLine()];
    }

    public function selectMargin(int $margin): void
    {
        if (in_array($margin, PriceCalculator::MARGINS, true)) {
            $this->margin = $margin;
            $this->custom_price = '';
        }
    }

    #[Computed]
    public function printer(): ?Printer
    {
        return $this->printers->firstWhere('id', $this->printer_id);
    }

    #[Computed]
    public function result(): array
    {
        $setting = $this->setting;
        $materials = $this->materials->keyBy('id');
        $printerRate = $this->printer?->hourlyRate($setting);

        $filaments = [];
        foreach ($this->lines as $line) {
            $material = $materials->get($line['material_id']);
            $filaments[] = [
                'grams' => $this->toFloat($line['grams']),
                'price_per_kg' => (float) ($material?->effectivePricePerKg($this->pricedMaterials) ?? 0),
            ];
        }

        $result = PriceCalculator::calculate(
            filaments: $filaments,
            printHours: $this->toFloat($this->print_hours) + $this->toFloat($this->print_minutes) / 60,
            printerRate: (float) ($printerRate ?? 0),
            plates: (int) $this->toFloat($this->plates),
            setupMinutesPerPlate: $this->toFloat($this->setup_minutes),
            postMinutes: $this->toFloat($this->post_minutes),
            laborRate: (float) $setting->labor_rate,
            modelingHours: $this->toFloat($this->modeling_hours),
            modelingRate: (float) ($setting->modeling_rate ?? 0),
            wasteFactor: (float) $setting->waste_factor,
            extras: $this->toFloat($this->extras),
            packaging: $this->toFloat($this->packaging),
            shipping: $this->toFloat($this->shipping),
            quantity: (int) $this->toFloat($this->quantity),
        );

        $custom = $this->toFloat($this->custom_price);
        $result['final_price'] = $custom > 0 ? $custom : $result['prices'][$this->margin]['price'];
        $result['final_margin'] = PriceCalculator::marginForPrice($result['total_cost'], $result['final_price']);
        $result['quantity'] = max(1, (int) $this->toFloat($this->quantity));
        $result['printer_rate'] = $printerRate;
        $result['print_hours'] = $this->toFloat($this->print_hours) + $this->toFloat($this->print_minutes) / 60;
        $result['warnings'] = $this->warnings($printerRate, $materials);

        return $result;
    }

    #[Computed]
    public function summary(): string
    {
        $r = $this->result;
        $materials = $this->materials->keyBy('id');
        $names = collect($this->lines)
            ->map(fn ($line) => $materials->get($line['material_id'])?->name)
            ->filter()->unique()->join(', ');

        $lines = [
            '3D-printimine'.($names ? ", {$names}" : ''),
            'Kogus: '.$r['quantity'].' tk',
            'Hind: '.Format::eur($r['final_price']).' (km-ta)',
        ];
        if ($r['quantity'] > 1) {
            $lines[] = 'Tükihind: '.Format::eur($r['final_price'] / $r['quantity']).' (km-ta)';
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<string>
     */
    private function warnings(?float $printerRate, $materials): array
    {
        $warnings = [];

        if ($this->printer === null) {
            $warnings[] = 'Vali printer.';
        } elseif ($printerRate === null) {
            $warnings[] = "{$this->printer->name}: ostuhind puudub, masina kulu on arvestamata.";
        }

        foreach ($this->lines as $line) {
            $material = $materials->get($line['material_id']);
            if ($material === null) {
                if ($this->toFloat($line['grams']) > 0) {
                    $warnings[] = 'Vali materjal'.($line['label'] ? " ({$line['label']})" : '').'.';
                }
            } elseif ($material->price_per_kg === null) {
                $estimate = $material->estimatedPricePerKg($this->pricedMaterials);
                $warnings[] = $estimate
                    ? "{$material->name}: kilohind puudub, arvestatud ".Format::number($estimate['price']).' €/kg ('.$estimate['basis'].'). Lisa õige hind lao lehel.'
                    : "{$material->name}: kilohind puudub ja sarnast toodet hinnaga pole, materjal on arvestamata (0 €).";
            } elseif ($material->out_of_stock) {
                $warnings[] = "{$material->name} on laost otsas.";
            }
        }

        $model = $this->import['printer_model'] ?? null;
        if ($model && $this->printer && ! $this->printerMatches($this->printer, $model)) {
            $warnings[] = "Fail on viilutatud printerile {$model}, valitud on {$this->printer->name}.";
        }

        if ($this->setting->modeling_rate === null && $this->toFloat($this->modeling_hours) > 0) {
            $warnings[] = 'Modelleerimise tunnihind on hinnaparameetrites määramata.';
        }

        return array_values(array_unique($warnings));
    }

    /**
     * 3MF-i filament → laos olev toode: sama materjal, eelistatult sama värv ja laos olemas.
     */
    private function matchMaterial(string $type, string $color = ''): ?int
    {
        $type = mb_strtolower(trim($type));
        $color = strtolower(substr(trim($color), 0, 7));

        $candidates = $this->materials->filter(fn (Material $m) => mb_strtolower($m->type ?: $m->name) === $type)
            ->whenEmpty(fn () => $this->materials->filter(fn (Material $m) => mb_strtolower($m->baseType()) === $type));

        return $candidates->sortBy(fn (Material $m) => [
            $color !== '' && $m->color_hex === $color ? 0 : 1,
            $m->stock_rolls > 0 ? 0 : 1,
            $m->name,
        ])->first()?->id;
    }

    private function matchPrinter(string $model): ?Printer
    {
        return $this->printers->first(fn (Printer $p) => $this->printerMatches($p, $model));
    }

    private function printerMatches(Printer $printer, string $model): bool
    {
        $model = mb_strtolower(trim($model));
        $short = mb_strtolower((string) $printer->model);

        return str_contains(mb_strtolower($printer->name), $model)
            || ($short !== '' && str_ends_with($model, ' '.$short));
    }

    /**
     * @return array{material_id: int|null, grams: string, label: string, color: string}
     */
    private function emptyLine(): array
    {
        return [
            'material_id' => $this->matchMaterial('PLA') ?? $this->materials->first()?->id,
            'grams' => '0',
            'label' => '',
            'color' => '',
        ];
    }

    private function toFloat(mixed $value): float
    {
        $value = str_replace([' ', ','], ['', '.'], trim((string) $value));

        return is_numeric($value) ? max(0.0, (float) $value) : 0.0;
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}; ?>

@php
    $r = $this->result;
    $fmt = fn ($v, $d = 2) => \App\Support\Format::number($v, $d);
    $eur = fn ($v) => \App\Support\Format::eur($v);
    $duration = function (int $seconds) {
        $h = intdiv($seconds, 3600);
        $m = (int) round(($seconds % 3600) / 60);

        return $h > 0 ? "{$h} h {$m} min" : "{$m} min";
    };
@endphp

<section class="w-full">
    <h1 class="mb-6 font-heading text-2xl font-bold tracking-tight text-black">Kalkulaator</h1>

    <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(22rem,0.75fr)]">
        {{-- Sisendid --}}
        <div class="pc-sheet divide-y divide-pc-rule/70">
            {{-- Printer ja filament --}}
            <div class="space-y-4 p-5">
                <h2 class="font-heading text-base font-semibold text-black">Printer ja filament</h2>

                <flux:select wire:model.live="printer_id" label="Printer">
                    @foreach ($this->printers as $printer)
                        @php $rate = $printer->hourlyRate($this->setting); @endphp
                        <flux:select.option :value="$printer->id">
                            {{ $printer->name }} — {{ $rate === null ? 'ostuhind puudub' : $fmt($rate).' €/h' }}
                        </flux:select.option>
                    @endforeach
                </flux:select>

                <div class="space-y-2">
                    <flux:label>Filament</flux:label>
                    @foreach ($lines as $i => $line)
                        <div class="grid grid-cols-[minmax(0,1fr)_8rem_auto] items-end gap-2" wire:key="line-{{ $i }}">
                            <flux:select wire:model.live="lines.{{ $i }}.material_id" placeholder="Vali materjal">
                                @foreach ($this->materials as $material)
                                    <flux:select.option :value="$material->id">
                                        {{ $material->name }} — {{ $material->price_per_kg === null ? 'hind puudub' : $fmt($material->price_per_kg).' €/kg' }}, {{ $material->stock_rolls > 0 ? 'laos '.$material->stock_rolls : 'otsas' }}
                                    </flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:input wire:model.live.debounce.400ms="lines.{{ $i }}.grams" type="number" step="0.01" min="0" placeholder="g" aria-label="Grammid" />
                            <flux:button variant="ghost" icon="x-mark" wire:click="removeLine({{ $i }})" aria-label="Eemalda rida" />
                        </div>
                        @if ($line['label'])
                            <p class="-mt-1 flex items-center gap-1.5 text-xs text-pc-muted">
                                Failis: {{ $line['label'] }}
                                @if ($line['color'] ?? '')
                                    <span class="inline-block size-3 rounded-full ring-1 ring-black/15" style="background-color: {{ $line['color'] }}" title="{{ $line['color'] }}"></span>
                                @endif
                            </p>
                        @endif
                    @endforeach
                    <button type="button" wire:click="addLine" class="text-sm text-pc-muted underline underline-offset-4 hover:text-black">Lisa filament</button>
                </div>
            </div>

            {{-- Kliendi mudel: 3D-vaade, asend ja slice'imine serveris (ainult seal, kus slicer on paigaldatud) --}}
            @if (config('printcraft.slicer.enabled'))
            @php
                $volumes = $this->printers->mapWithKeys(fn ($p) => [$p->id => [(int) ($p->build_x ?: 256), (int) ($p->build_y ?: 256), (int) ($p->build_z ?: 256)]]);
                $canSlice = (bool) $this->printerSlicer;
            @endphp
            <div class="p-5" x-data="modelSlicer({ volumes: @js($volumes), stored: @js($this->storedModels()) })">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="font-heading text-base font-semibold text-black">Kliendi mudel</h2>
                    <span class="text-xs text-pc-muted">STL, 3MF või OBJ. Viilutatud Bambu 3MF loetakse otse.</span>
                </div>

                <div wire:ignore>
                    <label
                        x-show="! hasModels"
                        class="mt-3 flex cursor-pointer flex-col items-center justify-center rounded-xl border border-dashed px-4 py-8 text-center text-sm transition-colors"
                        :class="dragging ? 'border-pc-700 bg-pc-canvas' : 'border-pc-rule hover:border-zinc-400'"
                        x-on:dragover.prevent="dragging = true"
                        x-on:dragleave.prevent="dragging = false"
                        x-on:drop.prevent="drop($event)"
                    >
                        <input type="file" accept=".stl,.3mf,.obj" multiple class="sr-only" x-on:change="addFiles($event.target.files); $event.target.value = ''">
                        <span x-show="! loading" class="text-zinc-700">Lohista siia kliendi fail või klõpsa, et fail valida</span>
                        <span x-show="loading" x-cloak class="text-zinc-700">Avan mudelit…</span>
                        <span class="mt-1 text-xs text-pc-muted">Mudel avaneb printeri plaadil. Pööra see õigesse asendisse ja slice'i serveris.</span>
                    </label>

                    <div x-show="hasModels" x-cloak class="mt-3 space-y-3"
                        x-on:dragover.prevent="dragging = true"
                        x-on:dragleave.prevent="dragging = false"
                        x-on:drop.prevent="drop($event)">
                        <div class="relative overflow-hidden rounded-xl border border-pc-rule" :class="dragging && 'ring-2 ring-pc-700'">
                            <div x-ref="viewport" class="h-[clamp(18rem,42vh,32rem)] w-full cursor-crosshair"></div>
                            <div class="pointer-events-none absolute inset-x-0 top-0 flex items-start justify-between gap-3 p-3 text-xs">
                                <span class="rounded-md bg-white/90 px-2 py-1 text-zinc-700">Klõpsa pinnal, mis peab jääma plaadi vastu. Lohista, et vaadet keerata.</span>
                                <span class="rounded-md bg-white/90 px-2 py-1 tabular-nums" :class="fits ? 'text-zinc-700' : 'font-medium text-red-700'" x-show="dims">
                                    <span x-text="dims"></span> mm<span x-show="! fits">, ei mahu printerisse</span>
                                </span>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm text-pc-muted">Pööra 90°</span>
                            <flux:button size="sm" x-on:click="rotate('x')">X</flux:button>
                            <flux:button size="sm" x-on:click="rotate('y')">Y</flux:button>
                            <flux:button size="sm" x-on:click="rotate('z')">Z</flux:button>
                            <flux:button size="sm" variant="ghost" x-on:click="resetOrientation()">Algne asend</flux:button>
                            <label class="ms-auto cursor-pointer text-sm text-pc-muted underline underline-offset-4 hover:text-black">
                                <input type="file" accept=".stl,.3mf,.obj" multiple class="sr-only" x-on:change="addFiles($event.target.files); $event.target.value = ''">
                                Lisa veel mudel
                            </label>
                        </div>

                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-pc-rule text-left text-xs text-pc-muted">
                                    <th class="py-1.5 pe-3 font-medium">Mudel</th>
                                    <th class="w-28 py-1.5 pe-3 font-medium">Koopiaid</th>
                                    <th class="w-10 py-1.5"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-pc-rule/50">
                                <template x-for="(model, index) in models" :key="model.id">
                                    <tr :class="selected === index ? 'bg-pc-canvas' : ''">
                                        <td class="py-1.5 pe-3">
                                            <button type="button" class="text-left" :class="selected === index ? 'font-medium text-black' : 'text-zinc-700 hover:text-black'" x-on:click="select(index)" x-text="model.name"></button>
                                            <span x-show="model.dirty" class="ms-2 text-xs text-pc-muted">muudetud</span>
                                        </td>
                                        <td class="py-1.5 pe-3">
                                            <input type="number" min="1" max="500" step="1" x-model.number="model.copies" class="w-20 rounded-md border border-pc-rule px-2 py-1 text-sm tabular-nums" aria-label="Koopiaid">
                                        </td>
                                        <td class="py-1.5 text-right">
                                            <button type="button" class="text-pc-muted hover:text-red-700" x-on:click="remove(index)" aria-label="Eemalda mudel">&times;</button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <p x-show="error" x-text="error" x-cloak class="mt-2 text-sm text-red-700"></p>
                </div>

                <div x-show="hasModels" x-cloak class="mt-5 space-y-4 border-t border-pc-rule/70 pt-4">
                    <h3 class="font-heading text-sm font-semibold text-black">Slice'imise seaded</h3>

                    @if (! $this->printer?->slicer_profile)
                        <p class="text-sm text-amber-800">Printeril {{ $this->printer?->name }} pole slicer'i profiili. Lisa see printerite lehel või vali teine printer.</p>
                    @elseif (! $this->printerSlicer)
                        <p class="text-sm text-amber-800">{{ \App\Support\Slicer\Slicer::ENGINES[$this->printer->slicer_engine ?: 'bambu'] ?? 'Slicer' }} programmi või profiili „{{ $this->printer->slicer_profile }}“ ei leitud. Kontrolli seadeid käsuga <code>php artisan printcraft:slicer</code>.</p>
                    @endif

                    <div class="grid gap-4 sm:grid-cols-3 2xl:grid-cols-7">
                        <flux:select wire:model.live="slicing.process" label="Profiil (kiht ja kvaliteet)" class="sm:col-span-3 2xl:col-span-2">
                            <flux:select.option value="">0,20 mm Standard (vaikimisi)</flux:select.option>
                            @foreach ($this->processProfiles as $profile)
                                <flux:select.option :value="$profile">{{ $profile }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:input wire:model.live.debounce.400ms="slicing.walls" label="Seinu" type="number" min="1" max="20" step="1" />
                        <flux:input wire:model.live.debounce.400ms="slicing.infill" label="Täide, %" type="number" min="0" max="100" step="1" />
                        <flux:select wire:model.live="slicing.pattern" label="Täite muster">
                            <flux:select.option value="">Profiili järgi</flux:select.option>
                            @foreach (\App\Support\Slicer\SliceOptions::PATTERNS as $value => $label)
                                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:input wire:model.live.debounce.400ms="slicing.top_layers" label="Ülemisi kihte" type="number" min="0" max="50" step="1" placeholder="profiil" />
                        <flux:input wire:model.live.debounce.400ms="slicing.bottom_layers" label="Alumisi kihte" type="number" min="0" max="50" step="1" placeholder="profiil" />
                    </div>

                    <div class="grid items-end gap-4 sm:grid-cols-3 2xl:grid-cols-6">
                        <flux:checkbox wire:model.live="slicing.supports" label="Tugistruktuurid" class="pb-2.5" />
                        <flux:select wire:model.live="slicing.support_type" label="Toe tüüp" :disabled="! $slicing['supports']">
                            @foreach (\App\Support\Slicer\SliceOptions::SUPPORT_TYPES as $value => $label)
                                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:input wire:model.live.debounce.400ms="slicing.support_angle" label="Toe nurk, °" type="number" min="0" max="90" step="1" placeholder="profiil" :disabled="! $slicing['supports']" />
                        <flux:select wire:model.live="slicing.seam" label="Õmblus">
                            @foreach (\App\Support\Slicer\SliceOptions::SEAMS as $value => $label)
                                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:checkbox wire:model.live="slicing.fuzzy_skin" label="Fuzzy skin" class="pb-2.5" />
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <flux:button variant="primary" x-on:click="slice()" x-bind:disabled="busy || {{ $canSlice ? 'false' : 'true' }}">
                            <span x-show="! busy">Slice'i serveris</span>
                            <span x-show="busy" x-cloak>Slice'in…</span>
                        </flux:button>
                        <span class="text-sm text-pc-muted">
                            {{ $this->printer?->name }}, {{ $this->materials->firstWhere('id', $lines[0]['material_id'] ?? null)?->name ?? 'materjal valimata' }}
                        </span>
                    </div>
                    @error('slicing') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                    @error('uploads') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                    @error('uploads.*') <p class="text-sm text-red-700">{{ $message }}</p> @enderror

                    @if ($slice_result)
                        <div class="rounded-xl bg-pc-canvas px-4 py-3 text-sm">
                            <p class="text-black">
                                <span class="font-medium tabular-nums">{{ $fmt($slice_result['grams']) }} g</span>,
                                <span class="tabular-nums">{{ $duration($slice_result['seconds']) }}</span>,
                                {{ $slice_result['plates'] }} {{ $slice_result['plates'] === 1 ? 'plaat' : 'plaati' }},
                                {{ $slice_result['objects'] }} detaili{{ $slice_result['support'] ? ', tugedega' : '' }}
                            </p>
                            <p class="mt-1 text-xs text-pc-muted">{{ $slice_result['engine'] ?? 'Bambu Studio' }}: {{ $slice_result['profiles']['process'] ?? '' }} ja {{ $slice_result['profiles']['filament'] ?? '' }}. Aeg, kaal ja kogus on kantud allpool kalkulaatorisse.</p>
                        </div>
                    @endif
                </div>
            </div>

            @endif

            {{-- Viilutatud 3MF-fail (Bambu Studio või OrcaSlicer) --}}
            <div class="p-5" x-data="threeMfImport">
                <h2 class="font-heading text-base font-semibold text-black">{{ config('printcraft.slicer.enabled') ? 'Või: viilutatud 3MF-fail' : 'Viilutatud 3MF-fail' }}</h2>

                @if ($import)
                    <div class="mt-3 flex flex-wrap items-baseline justify-between gap-2 text-sm">
                        <span class="font-medium text-black">{{ $import['file'] }}</span>
                        <span class="text-pc-muted">
                            {{ $import['printer_model'] ?? 'printer teadmata' }}
                            <button type="button" wire:click="clearImport" class="ms-3 text-pc-muted underline underline-offset-4 hover:text-black">Eemalda</button>
                        </span>
                    </div>
                    <table class="mt-3 w-full text-sm tabular-nums">
                        <thead>
                            <tr class="border-b border-pc-rule text-left text-xs text-pc-muted">
                                <th class="py-1.5 pe-3 font-medium">Plaat</th>
                                <th class="py-1.5 pe-3 font-medium">Aeg</th>
                                <th class="py-1.5 pe-3 text-right font-medium">Filament, g</th>
                                <th class="py-1.5 text-right font-medium">Detaile</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-pc-rule/50">
                            @foreach ($import['plates'] as $plate)
                                <tr>
                                    <td class="py-1.5 pe-3">{{ $plate['index'] }}</td>
                                    <td class="py-1.5 pe-3">{{ $duration($plate['seconds']) }}</td>
                                    <td class="py-1.5 pe-3 text-right">{{ $fmt($plate['grams']) }}</td>
                                    <td class="py-1.5 text-right">{{ $plate['objects'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @php($objects = (int) collect($import['plates'])->sum('objects'))
                    @if ($objects > 1)
                        <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                            <span class="text-zinc-700">Failis on {{ $objects }} detaili. Kliendile:</span>
                            <flux:button size="sm" :variant="(int) $parts_per_unit === $objects && (int) $quantity === 1 ? 'primary' : 'filled'" wire:click="importAs('set')">1 komplekt</flux:button>
                            <flux:button size="sm" :variant="(int) $quantity === $objects && (int) $parts_per_unit === 1 ? 'primary' : 'filled'" wire:click="importAs('pieces')">{{ $objects }} eraldi tükki</flux:button>
                        </div>
                    @endif
                @endif

                <label
                    class="mt-3 flex cursor-pointer flex-col items-center justify-center rounded-xl border border-dashed px-4 py-6 text-center text-sm transition-colors"
                    :class="dragging ? 'border-pc-700 bg-pc-canvas' : 'border-pc-rule hover:border-zinc-400'"
                    x-on:dragover.prevent="dragging = true"
                    x-on:dragleave.prevent="dragging = false"
                    x-on:drop.prevent="drop($event)"
                >
                    <input type="file" accept=".3mf" class="sr-only" x-on:change="load($event.target.files[0]); $event.target.value = ''">
                    <span x-show="! busy" class="text-zinc-700">
                        {{ $import ? 'Vali teine fail' : 'Lohista siia viilutatud .3mf fail või klõpsa, et fail valida' }}
                    </span>
                    <span x-show="busy" x-cloak class="text-zinc-700">Loen faili…</span>
                    @unless ($import)
                        <span class="mt-1 text-xs text-pc-muted">Bambu Studios või OrcaSlicer'is: „Slice all“, siis salvesta projekt. Fail jääb sinu arvutisse, loetakse ainult aeg ja kaal.</span>
                    @endunless
                </label>
                <p x-show="error" x-text="error" x-cloak class="mt-2 text-sm text-red-700"></p>
                @error('import') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            {{-- Aeg --}}
            <div class="space-y-4 p-5">
                <h2 class="font-heading text-base font-semibold text-black">Aeg</h2>
                <div class="grid gap-4 sm:grid-cols-3">
                    <flux:input wire:model.live.debounce.400ms="plates" label="Plaate" type="number" step="1" min="0" />
                    <flux:input wire:model.live.debounce.400ms="print_hours" label="Printimine, h" type="number" step="1" min="0" />
                    <flux:input wire:model.live.debounce.400ms="print_minutes" label="ja min" type="number" step="1" min="0" />
                </div>
                <div class="grid gap-4 sm:grid-cols-3">
                    <flux:input wire:model.live.debounce.400ms="setup_minutes" label="Seadistus plaadi kohta, min" type="number" step="0.5" min="0" />
                    <flux:input wire:model.live.debounce.400ms="post_minutes" label="Järeltöötlus kokku, min" type="number" step="1" min="0" />
                    <flux:input wire:model.live.debounce.400ms="modeling_hours" label="Modelleerimine, h" type="number" step="0.25" min="0" />
                </div>
            </div>

            {{-- Lisakulud ja kogus --}}
            <div class="space-y-4 p-5">
                <h2 class="font-heading text-base font-semibold text-black">Lisakulud ja kogus</h2>
                <div class="grid gap-4 sm:grid-cols-4">
                    <flux:input wire:model.live.debounce.400ms="extras" label="Ostetud detailid, €" type="number" step="0.01" min="0" />
                    <flux:input wire:model.live.debounce.400ms="packaging" label="Pakend, €" type="number" step="0.01" min="0" />
                    <flux:input wire:model.live.debounce.400ms="shipping" label="Saatmine, €" type="number" step="0.01" min="0" />
                    <flux:input wire:model.live.debounce.400ms="quantity" label="Kogus kliendile, tk" type="number" step="1" min="1" />
                </div>
                <div class="grid gap-4 sm:grid-cols-4">
                    <flux:input wire:model.live.debounce.400ms="parts_per_unit" label="Detaile ühes tükis" type="number" step="1" min="1" description="Komplekt mitmest detailist on kliendile 1 tk" />
                </div>
                <p class="text-xs text-pc-muted">Saatmine siin läheb detaili hinna sisse koos marginaaliga. Transpordi eraldi real paned tellimuse lehel pakkumise juurde.</p>
            </div>
        </div>

        {{-- Tulemus --}}
        <aside class="pc-sheet lg:sticky lg:top-6">
            <div class="border-b border-pc-rule/70 p-5">
                <p class="text-sm text-pc-muted">Hind ilma käibemaksuta</p>
                <p class="mt-1 font-heading text-4xl font-bold tracking-tight text-black tabular-nums" data-test="final-price">{{ $eur($r['final_price']) }}</p>
                <p class="mt-1 text-sm text-zinc-700 tabular-nums">
                    @if ($r['quantity'] > 1)
                        {{ $r['quantity'] }} tk, tükk {{ $eur($r['final_price'] / $r['quantity']) }}.
                    @endif
                    Marginaal {{ $r['final_margin'] === null ? '–' : $fmt($r['final_margin'], 0).' %' }}.
                </p>
            </div>

            <table class="w-full text-sm tabular-nums">
                <thead>
                    <tr class="border-b border-pc-rule text-left text-xs text-pc-muted">
                        <th class="px-5 py-2 font-medium">Marginaal</th>
                        <th class="px-5 py-2 text-right font-medium">Hind</th>
                        <th class="px-5 py-2 text-right font-medium">Tükk</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($r['prices'] as $row)
                        @php($active = $custom_price === '' && $margin === $row['margin'])
                        <tr
                            wire:click="selectMargin({{ $row['margin'] }})"
                            @class([
                                'cursor-pointer border-b border-pc-rule/50',
                                'bg-pc-canvas font-semibold text-black' => $active,
                                'text-zinc-700 hover:bg-pc-canvas/60' => ! $active,
                            ])
                        >
                            <td class="px-5 py-2">
                                <span @class(['me-2 inline-block size-2 rounded-full', 'bg-pc-700' => $active, 'bg-transparent' => ! $active])></span>{{ $row['margin'] }} %
                            </td>
                            <td class="px-5 py-2 text-right">{{ $eur($row['price']) }}</td>
                            <td class="px-5 py-2 text-right">{{ $eur($row['unit_price']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="border-b border-pc-rule/70 px-5 py-3">
                <flux:input wire:model.live.debounce.500ms="custom_price" label="Oma hind kokku, €" type="number" step="0.01" min="0" placeholder="näiteks ümardatud hind" />
            </div>

            <table class="w-full text-sm tabular-nums">
                <tbody class="divide-y divide-pc-rule/50">
                    <tr>
                        <td class="px-5 py-2 text-zinc-600">Materjal <span class="text-pc-muted">({{ $fmt($r['grams'], 0) }} g × {{ $fmt($this->setting->waste_factor) }})</span></td>
                        <td class="px-5 py-2 text-right text-black">{{ $eur($r['material']) }}</td>
                    </tr>
                    <tr>
                        <td class="px-5 py-2 text-zinc-600">Printer <span class="text-pc-muted">({{ $fmt($r['print_hours'], 1) }} h × {{ $r['printer_rate'] === null ? '–' : $fmt($r['printer_rate']) }} €/h)</span></td>
                        <td class="px-5 py-2 text-right text-black">{{ $eur($r['machine']) }}</td>
                    </tr>
                    <tr>
                        <td class="px-5 py-2 text-zinc-600">Töö <span class="text-pc-muted">({{ $fmt($r['labor_minutes'], 0) }} min)</span></td>
                        <td class="px-5 py-2 text-right text-black">{{ $eur($r['labor']) }}</td>
                    </tr>
                    @if ($r['modeling'] > 0)
                        <tr>
                            <td class="px-5 py-2 text-zinc-600">Modelleerimine</td>
                            <td class="px-5 py-2 text-right text-black">{{ $eur($r['modeling']) }}</td>
                        </tr>
                    @endif
                    @if ($r['extras'] > 0)
                        <tr>
                            <td class="px-5 py-2 text-zinc-600">Ostetud detailid</td>
                            <td class="px-5 py-2 text-right text-black">{{ $eur($r['extras']) }}</td>
                        </tr>
                    @endif
                    @if ($r['shipping'] > 0)
                        <tr>
                            <td class="px-5 py-2 text-zinc-600">Pakend ja saatmine</td>
                            <td class="px-5 py-2 text-right text-black">{{ $eur($r['shipping']) }}</td>
                        </tr>
                    @endif
                    <tr class="font-semibold">
                        <td class="px-5 py-2 text-black">Kulu kokku</td>
                        <td class="px-5 py-2 text-right text-black">{{ $eur($r['total_cost']) }}</td>
                    </tr>
                </tbody>
            </table>

            @if ($r['warnings'])
                <ul class="space-y-1 border-t border-pc-rule/70 px-5 py-3 text-sm text-amber-800">
                    @foreach ($r['warnings'] as $warning)
                        <li>{{ $warning }}</li>
                    @endforeach
                </ul>
            @endif

            <div class="space-y-3 border-t border-pc-rule/70 px-5 py-4">
                <h3 class="font-heading text-sm font-semibold text-black">{{ $item_id ? 'Uuenda tellimuse detaili' : 'Salvesta tellimusele' }}</h3>
                @if ($this->openOrders->isEmpty())
                    <p class="text-sm text-pc-muted">
                        Avatud tellimusi pole.
                        <a href="{{ route('orders.index') }}" wire:navigate class="underline underline-offset-4 hover:text-black">Loo tellimus</a>, siis saad hinna sinna salvestada.
                    </p>
                @else
                    <flux:select wire:model.live="order_id" placeholder="Vali tellimus" aria-label="Tellimus" :disabled="(bool) $item_id">
                        @foreach ($this->openOrders as $o)
                            <flux:select.option :value="$o->id">{{ $o->number }}, {{ $o->customer->name }}: {{ \Illuminate\Support\Str::limit($o->title, 40) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    @error('order_id') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                    <flux:input wire:model="item_name" placeholder="Detaili nimetus pakkumisel" aria-label="Detaili nimetus" />
                    @error('item_name') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                    <div class="flex items-center gap-3">
                        <flux:button variant="primary" wire:click="saveToOrder">{{ $item_id ? 'Uuenda detaili' : 'Lisa tellimusele' }}</flux:button>
                        @if ($order_id)
                            <a href="{{ route('orders.show', $order_id) }}" wire:navigate class="text-sm text-pc-muted underline underline-offset-4 hover:text-black">Ava tellimus</a>
                        @endif
                    </div>
                @endif
            </div>

            <div class="border-t border-pc-rule/70 px-5 py-3" x-data="{ copied: false }">
                <button
                    type="button"
                    class="text-sm text-pc-muted underline underline-offset-4 hover:text-black"
                    data-summary="{{ $this->summary }}"
                    x-on:click="navigator.clipboard.writeText($el.dataset.summary).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
                >
                    <span x-show="! copied">Kopeeri hind kliendile saatmiseks</span>
                    <span x-show="copied" x-cloak>Kopeeritud</span>
                </button>
            </div>
        </aside>
    </div>
</section>
