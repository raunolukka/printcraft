<?php

use App\Models\Material;
use App\Models\MaterialBarcode;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceLine;
use App\Models\StockMovement;
use App\Support\Format;
use App\Support\Slicer\Slicer;
use App\Support\Stock\Ean;
use App\Support\Stock\FilamentCatalog;
use App\Support\Stock\InvoiceImporter;
use App\Support\Stock\StockListImport;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Ladu')] class extends Component {
    /** Käsitsi sisestatud või skaneeritud kood */
    public string $code = '';

    /** Viimati skaneeritud toode */
    public ?int $scannedId = null;

    public bool $showInactive = false;

    /** Laoseisu otsing (tooted ilma koodita, nt Creality) */
    public string $filter = '';

    /** Nimekiri lattu: tekst, eelvaate read ja välja jäetud read (rea nr => true) */
    public string $importText = '';
    public array $importRows = [];
    public array $importSkip = [];

    /** Inventuur: nimekirja kogus saab laoseisuks (muidu lisatakse juurde) */
    public bool $importInventory = false;

    /** Inventuur: nimekirjast puuduvad tooted nulli */
    public bool $importZeroOthers = false;

    /** Lahti olev ostuarve */
    public ?int $invoiceId = null;

    /** Arverea seos laotootega: rea id => toote id ('' = loo uus toode) */
    public array $lineMaterials = [];

    public ?int $editingId = null;

    /** Muudetav toode on arvelt loodud mustand: salvestamine kinnitab selle */
    public bool $editingDraft = false;

    /** Muudetava toote hind tuleb ostude keskmisest (siis vormis hinda ei muudeta) */
    public string $purchaseInfo = '';

    /** Mustandi ühendamine: mustandi id => olemasoleva toote id */
    public array $mergeInto = [];

    /** Salvestamisel leitud sama toode laos */
    public ?int $duplicateId = null;

    /** Tundmatu kood kuulub olemasolevale tootele (toote id) */
    public string $attachTo = '';

    public string $name = '';
    public string $brand = '';
    public string $line = '';
    public string $type = '';
    public string $color_name = '';
    public string $color_hex = '';
    public string $ean = '';
    public string $roll_grams = '1000';
    public string $roll_price = '';
    public string $initial_rolls = '1';
    public string $description = '';
    public string $slicer_filament = '';
    public bool $is_active = true;

    #[Computed]
    public function materials()
    {
        return Material::query()
            ->with('barcodes')
            ->where('is_draft', false)
            ->when(! $this->showInactive, fn ($q) => $q->where('is_active', true))
            ->orderByDesc('is_active')
            ->orderByRaw('coalesce(type, name)')
            ->orderBy('name')
            ->get();
    }

    /**
     * Laoseisu nimekiri otsingu järgi: iga otsingusõna peab sobima nime või koodiga.
     * Eestikeelne värv leiab ka ingliskeelse (must → Black).
     */
    #[Computed]
    public function stockList()
    {
        $words = preg_split('/\s+/u', mb_strtolower(trim($this->filter)), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return $this->materials;
        }

        return $this->materials->filter(function (Material $material) use ($words) {
            $haystack = mb_strtolower($material->name.' '.$material->barcodes->pluck('ean')->join(' '));

            foreach ($words as $word) {
                $candidates = array_unique([$word, ...FilamentCatalog::colorKeyTokens($word)]);
                if (! collect($candidates)->contains(fn (string $candidate) => str_contains($haystack, $candidate))) {
                    return false;
                }
            }

            return true;
        });
    }

    /** Arvelt loodud tooted, mis ootavad kinnitamist. */
    #[Computed]
    public function drafts()
    {
        return Material::query()->where('is_draft', true)->orderBy('name')->get();
    }

    #[Computed]
    public function scanned(): ?Material
    {
        return $this->scannedId ? Material::with('barcodes')->find($this->scannedId) : null;
    }

    /** Muudetava toote koodid. */
    #[Computed]
    public function editingCodes()
    {
        return $this->editingId ? MaterialBarcode::where('material_id', $this->editingId)->orderBy('id')->get() : collect();
    }

    #[Computed]
    public function duplicateMaterial(): ?Material
    {
        return $this->duplicateId ? Material::find($this->duplicateId) : null;
    }

    /**
     * Juba tekkinud topelttooted: sama tootja, materjal, värv ja rulli kaal.
     *
     * @return list<\Illuminate\Support\Collection<int, Material>>
     */
    #[Computed]
    public function duplicateGroups(): array
    {
        return Material::query()
            ->with('barcodes')
            ->where('is_draft', false)
            ->whereNotNull('brand')
            ->orderByDesc('stock_rolls')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Material $m) => $m->productKey() ?? 'id-'.$m->id)
            ->filter(fn ($group) => $group->count() > 1)
            ->values()
            ->all();
    }

    #[Computed]
    public function movements()
    {
        return StockMovement::query()->with(['material', 'user'])->latest('id')->limit(8)->get();
    }

    /** @return list<string> */
    #[Computed]
    public function brands(): array
    {
        return Material::query()->whereNotNull('brand')->distinct()->orderBy('brand')->pluck('brand')->all();
    }

    /** Materjalid valikuks: varem sisestatud ja tavalised. @return list<string> */
    #[Computed]
    public function typeChoices(): array
    {
        return collect(Material::query()->whereNotNull('type')->distinct()->pluck('type'))
            ->merge(Material::TYPES)
            ->map(fn ($type) => trim((string) $type))
            ->filter()
            ->unique(fn (string $type) => mb_strtolower($type))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /** Varem sisestatud värvid; sama materjali omad eespool. @return list<string> */
    #[Computed]
    public function colorChoices(): array
    {
        $type = mb_strtolower(trim($this->type));

        return Material::query()
            ->whereNotNull('color_name')
            ->get(['type', 'color_name'])
            ->sortBy(fn (Material $m) => mb_strtolower(trim((string) $m->type)) === $type ? 0 : 1)
            ->pluck('color_name')
            ->unique(fn ($color) => mb_strtolower((string) $color))
            ->values()
            ->all();
    }

    /** Varem sisestatud kasutusalad. @return list<string> */
    #[Computed]
    public function descriptionChoices(): array
    {
        return Material::query()->whereNotNull('description')->distinct()->orderBy('description')->limit(50)->pluck('description')->all();
    }

    /**
     * Viimati lisatud erinevad tooted (tootja + materjal + rulli kaal) uue toote aluseks.
     *
     * @return \Illuminate\Support\Collection<int, Material>
     */
    #[Computed]
    public function templates()
    {
        return Material::query()
            ->where('is_draft', false)
            ->whereNotNull('brand')
            ->latest('id')
            ->limit(200)
            ->get()
            ->unique(fn (Material $m) => mb_strtolower(trim($m->brand).'|'.trim((string) $m->type)).'|'.$m->roll_grams)
            ->take(8)
            ->values();
    }

    /** Uus toode olemasoleva põhjal: kõik peale värvi ja koodi tuleb sealt. */
    public function useTemplate(int $id): void
    {
        $material = Material::findOrFail($id);

        $this->brand = (string) $material->brand;
        $this->line = (string) $material->line;
        $this->type = (string) $material->type;
        $this->roll_grams = (string) $material->roll_grams;
        $this->roll_price = $material->rollPrice() === null ? '' : number_format($material->rollPrice(), 2, '.', '');
        $this->description = (string) $material->description;
        $this->slicer_filament = (string) $material->slicer_filament;
        $this->color_name = '';
        $this->color_hex = '';
        $this->duplicateId = null;
        $this->resetValidation();

        unset($this->colorOptions, $this->colorChoices, $this->duplicateMaterial);
    }

    /**
     * Tootja värvid (SpoolmanDB): tootja + materjal + kirjutatud värv.
     *
     * @return list<array{brand: string, line: string, material: string, color: string, hex: string, grams: int|null}>
     */
    #[Computed]
    public function colorOptions(): array
    {
        if (trim($this->brand) === '' || trim($this->type) === '') {
            return [];
        }

        return FilamentCatalog::search($this->brand, $this->type, $this->color_name, 24);
    }

    /** Värv tootja nimekirjast: nimi, toon ja rulli kaal tulevad tootjalt. */
    public function pickColor(int $index): void
    {
        $option = $this->colorOptions[$index] ?? null;
        if ($option === null) {
            return;
        }

        $this->brand = $option['brand'];
        // Kirjutatud materjal jääb (nt „PETG Basic“), kui see sisaldab tootja materjali ja sarja
        $typed = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($this->type)) ?: [];
        $needed = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($option['material'].' '.$option['line']), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        if (array_diff($needed, $typed) !== []) {
            $this->type = trim($option['material'].' '.$option['line']);
        }
        $this->color_name = $option['color'];
        $this->color_hex = $option['hex'];
        if ($option['grams'] && ! $this->editingId) {
            $this->roll_grams = (string) $option['grams'];
        }

        unset($this->colorOptions);
    }

    /**
     * Bambu Studio filamendid valikuks (ainult seal, kus slicer on paigaldatud).
     *
     * @return list<string>
     */
    #[Computed]
    public function slicerFilaments(): array
    {
        return config('printcraft.slicer.enabled') ? Slicer::make(Slicer::BAMBU)->filamentBases() : [];
    }

    #[Computed]
    public function invoices()
    {
        return PurchaseInvoice::query()->withCount('lines')->latest('invoice_date')->latest('id')->limit(8)->get();
    }

    #[Computed]
    public function invoice(): ?PurchaseInvoice
    {
        return $this->invoiceId ? PurchaseInvoice::with('lines.material')->find($this->invoiceId) : null;
    }

    /** Valik arverea sidumiseks: kõik tooted nime järgi. */
    #[Computed]
    public function materialChoices()
    {
        return Material::query()->orderBy('is_draft')->orderByDesc('is_active')->orderBy('name')->get(['id', 'name', 'is_active', 'is_draft']);
    }

    /** Brauser luges PDF-ist teksti. */
    public function importInvoice(string $text, string $fileName = ''): void
    {
        try {
            ['invoice' => $invoice, 'created' => $created] = InvoiceImporter::import(mb_substr($text, 0, 200000), $fileName, auth()->user());
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        $this->openInvoice($invoice->id);
        Flux::toast(
            variant: $created ? 'success' : 'warning',
            text: $created
                ? "Arve {$invoice->invoice_number}: {$invoice->lines()->count()} filamendirida. Vaata seosed üle."
                : "Arve {$invoice->invoice_number} on juba üles laaditud.",
        );
        unset($this->invoices);
    }

    public function openInvoice(int $id): void
    {
        $invoice = PurchaseInvoice::with('lines')->findOrFail($id);
        $this->invoiceId = $invoice->id;
        $this->lineMaterials = $invoice->lines->mapWithKeys(fn (PurchaseInvoiceLine $line) => [$line->id => (string) $line->material_id])->all();
        unset($this->invoice);
    }

    public function closeInvoice(): void
    {
        $this->invoiceId = null;
        $this->lineMaterials = [];
    }

    /** Arverea seose muutmine valikust. */
    public function updatedLineMaterials(mixed $value, string $key): void
    {
        $line = PurchaseInvoiceLine::with('invoice')->where('purchase_invoice_id', $this->invoiceId)->findOrFail((int) $key);
        $previous = $line->material;
        $materialId = $value === '' ? null : Material::findOrFail((int) $value)->id;
        $line->update(['material_id' => $materialId]);

        // Juba arvestatud arve: mõlema toote keskmine hind uuesti
        if ($line->invoice->prices_applied_at) {
            $previous?->recalculatePrice();
            $line->refresh()->material?->recalculatePrice();
        }
        unset($this->invoice, $this->materials);
    }

    /** Hinnad arvelt; vastuvõtul ka kogused lattu. */
    public function applyInvoice(bool $receive): void
    {
        $invoice = PurchaseInvoice::findOrFail($this->invoiceId);

        try {
            $result = InvoiceImporter::apply($invoice, $receive, auth()->user());
        } catch (\RuntimeException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        $parts = ["{$result['prices']} toote keskmine hind uuendatud"];
        if ($receive) {
            $parts[] = "{$result['rolls']} rulli lattu";
        }
        if ($result['created']) {
            $parts[] = "{$result['created']} uut toodet";
        }
        Flux::toast(variant: 'success', text: "Arve {$invoice->invoice_number}: ".implode(', ', $parts).'.');

        $this->openInvoice($invoice->id);
        unset($this->invoices, $this->materials, $this->movements, $this->materialChoices, $this->drafts);
    }

    /** Käsitsi sisestatud kood. */
    public function search(): void
    {
        $this->lookup($this->code);
    }

    /** Skanner leidis koodi või kasutaja sisestas selle käsitsi. */
    public function lookup(string $code): void
    {
        $this->resetErrorBag('code');
        $ean = Ean::normalize($code);

        if ($ean === null) {
            $this->addError('code', 'Kood „'.mb_substr(trim($code), 0, 30).'“ ei ole korrektne triipkood. Proovi uuesti või sisesta käsitsi.');

            return;
        }

        $this->code = '';
        $material = Material::findByEan($ean);

        if ($material) {
            $this->scannedId = $material->id;
            unset($this->scanned);

            return;
        }

        $this->scannedId = null;
        $this->create($ean);
    }

    public function create(?string $ean = null): void
    {
        $this->resetForm();
        $this->ean = (string) $ean;
        Flux::modal('material-form')->show();
    }

    public function edit(int $id): void
    {
        $material = Material::findOrFail($id);

        $this->resetValidation();
        $this->reset('duplicateId', 'attachTo');
        $this->editingId = $material->id;
        unset($this->editingCodes, $this->duplicateMaterial);
        $this->editingDraft = $material->is_draft;
        $totals = $material->purchaseTotals();
        $this->purchaseInfo = $totals['rolls'] > 0
            ? "Ostude keskmine: {$totals['rolls']} rulli, {$totals['purchases']} ostu. Uus ost (arve või hinnaga vastuvõtt) muudab keskmist."
            : '';
        $this->name = $material->name;
        $this->brand = (string) $material->brand;
        $this->line = (string) $material->line;
        $this->type = (string) $material->type;
        $this->color_name = (string) $material->color_name;
        $this->color_hex = (string) $material->color_hex;
        $this->ean = '';
        $this->roll_grams = (string) $material->roll_grams;
        $this->roll_price = $material->rollPrice() === null ? '' : number_format($material->rollPrice(), 2, '.', '');
        $this->description = (string) $material->description;
        $this->slicer_filament = (string) $material->slicer_filament;
        $this->is_active = $material->is_active;

        Flux::modal('material-form')->show();
    }

    public function save(): void
    {
        $this->resetValidation();
        $ean = $this->ean === '' ? null : Ean::normalize($this->ean);

        if ($this->ean !== '' && $ean === null) {
            $this->addError('ean', 'Kood ei ole korrektne: EAN-il on 8 või 13 numbrit (viimane on kontrollnumber), tootja oma koodil vähemalt 6 märki.');

            return;
        }

        $this->ean = (string) $ean;
        $this->duplicateId = null;

        $owner = $ean === null ? null : MaterialBarcode::with('material')->where('ean', $ean)->first();
        if ($owner && $owner->material_id !== $this->editingId) {
            $this->addError('ean', "Kood {$ean} on juba tootel {$owner->material?->name}.");

            return;
        }

        $data = $this->validate([
            'brand' => ['nullable', 'string', 'max:60'],
            'line' => ['nullable', 'string', 'max:60'],
            'name' => $this->brand === ''
                ? ['required', 'string', 'max:50', Rule::unique('materials', 'name')->ignore($this->editingId)]
                : ['nullable'],
            'type' => ['required', 'string', 'max:30'],
            'color_name' => ['nullable', 'string', 'max:40'],
            'color_hex' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'roll_grams' => ['required', 'integer', 'min:100', 'max:10000'],
            'roll_price' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'initial_rolls' => ['required', 'integer', 'min:0', 'max:200'],
            'description' => ['nullable', 'string', 'max:255'],
            'slicer_filament' => ['nullable', 'string', 'max:100'],
            'is_active' => ['boolean'],
        ], [
            'color_hex.regex' => 'Vali värv värvivalijast.',
        ], [
            'brand' => 'tootja',
            'line' => 'sari',
            'name' => 'nimi',
            'type' => 'materjal',
            'color_name' => 'värv',
            'roll_grams' => 'rulli kaal',
            'roll_price' => 'rulli hind',
            'initial_rolls' => 'rulle',
            'description' => 'kasutusala',
        ]);

        $attributes = [
            'brand' => $data['brand'] ?: null,
            'line' => $data['line'] ?: null,
            'type' => trim($data['type']),
            'color_name' => $data['color_name'] ?: null,
            'color_hex' => $data['color_hex'] ? strtolower($data['color_hex']) : null,
            'roll_grams' => (int) $data['roll_grams'],
            'price_per_kg' => $data['roll_price'] === null || $data['roll_price'] === ''
                ? null
                : round((float) $data['roll_price'] / ((int) $data['roll_grams'] / 1000), 2),
            'description' => $data['description'] ?: null,
            'slicer_filament' => $data['slicer_filament'] ?: null,
            'is_active' => $data['is_active'],
        ];
        if ($this->brand === '') {
            $attributes['name'] = $data['name'];
        }

        // Topelttooteid ei tehta: sama toode laos → kasuta seda
        $probe = $this->editingId ? Material::findOrFail($this->editingId)->fill($attributes) : new Material($attributes);
        if ($duplicate = $probe->duplicate()) {
            $this->duplicateId = $duplicate->id;
            unset($this->duplicateMaterial);
            $this->addError('duplicate', "Sama toode on juba laos: {$duplicate->name}.");

            return;
        }

        $confirmed = false;
        if ($this->editingId) {
            $material = Material::findOrFail($this->editingId);
            $confirmed = $material->is_draft;
            if ($material->hasPurchasePrice()) {
                // Hind tuleb ostude keskmisest, vormist seda üle ei kirjutata
                unset($attributes['price_per_kg']);
            }
            $material->update($attributes + ['is_draft' => false]);
            if ($ean !== null) {
                $material->addBarcode($ean);
            }
            $material->recalculatePrice();
        } else {
            $material = Material::create($attributes + ['ean' => $ean]);
            if ((int) $data['initial_rolls'] > 0) {
                // Hinnaga vastuvõtt läheb keskmise hinna arvutusse
                $rollPrice = $data['roll_price'] === null || $data['roll_price'] === '' ? null : (float) $data['roll_price'];
                $material->adjustStock((int) $data['initial_rolls'], auth()->user(), 'Lisatud lattu', $rollPrice);
            }
            $this->scannedId = $material->id;
        }

        Flux::modal('material-form')->close();
        Flux::toast(variant: 'success', text: match (true) {
            $confirmed => "{$material->name} kinnitatud.",
            (bool) $this->editingId => "{$material->name} salvestatud.",
            default => "{$material->name} lisatud, laos {$this->rolls($material->stock_rolls)}.",
        });

        $this->resetForm();
        unset($this->materials, $this->stockList, $this->scanned, $this->movements, $this->brands, $this->drafts, $this->materialChoices, $this->duplicateGroups,
            $this->typeChoices, $this->colorChoices, $this->descriptionChoices, $this->templates);
    }

    /**
     * Vormis leitud sama toode laos: uus kood ja rullid lähevad sinna,
     * muudetav toode või mustand liidetakse selle külge.
     */
    public function useDuplicate(): void
    {
        $target = Material::where('is_draft', false)->findOrFail($this->duplicateId);
        $ean = $this->ean === '' ? null : Ean::normalize($this->ean);
        $user = auth()->user();

        try {
            if ($this->editingId) {
                Material::findOrFail($this->editingId)->mergeInto($target, $user);
                $text = "Liidetud tootega {$target->fresh()->name}.";
            } else {
                $rolls = max(0, (int) $this->initial_rolls);
                $rollPrice = is_numeric($this->roll_price) && (float) $this->roll_price > 0 ? (float) $this->roll_price : null;
                if ($rolls > 0) {
                    $target->adjustStock($rolls, $user, 'Lisatud lattu', $rollPrice);
                }
                $text = "{$target->name}: laos {$this->rolls($target->fresh()->stock_rolls)}.";
            }

            if ($ean !== null) {
                $target->addBarcode($ean);
                $text .= " Kood {$ean} lisatud.";
            }
        } catch (\RuntimeException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        $this->scannedId = $target->id;
        Flux::modal('material-form')->close();
        Flux::toast(variant: 'success', text: $text);

        $this->resetForm();
        unset($this->materials, $this->stockList, $this->scanned, $this->movements, $this->drafts, $this->materialChoices, $this->duplicateGroups, $this->invoice);
    }

    /** Tundmatu kood on olemasoleva toote teine kood (nt täitepakk või uus pakend). */
    public function attachCode(): void
    {
        $target = Material::where('is_draft', false)->find((int) $this->attachTo);
        $ean = Ean::normalize($this->ean);

        if ($target === null || $ean === null) {
            $this->addError('attachTo', 'Vali toode, millele kood lisada.');

            return;
        }

        try {
            $target->addBarcode($ean);
        } catch (\RuntimeException $e) {
            $this->addError('attachTo', $e->getMessage());

            return;
        }

        $this->scannedId = $target->id;
        Flux::modal('material-form')->close();
        Flux::toast(variant: 'success', text: "Kood {$ean} lisatud tootele {$target->name}.");

        $this->resetForm();
        unset($this->materials, $this->stockList, $this->scanned);
    }

    /** Koodi eemaldamine muudetavalt tootelt. */
    public function removeCode(int $barcodeId): void
    {
        $barcode = MaterialBarcode::where('material_id', $this->editingId)->findOrFail($barcodeId);
        $barcode->delete();

        Flux::toast(text: "Kood {$barcode->ean} eemaldatud.");
        unset($this->editingCodes, $this->materials, $this->scanned);
    }

    /** Topelttoodete grupp üheks: valitud toode jääb, teised liidetakse selle külge. */
    public function mergeDuplicates(int $keepId): void
    {
        $keep = Material::where('is_draft', false)->findOrFail($keepId);
        $key = $keep->productKey();

        $others = Material::query()
            ->where('is_draft', false)
            ->whereKeyNot($keep->id)
            ->whereNotNull('brand')
            ->get()
            ->filter(fn (Material $m) => $key !== null && $m->productKey() === $key);

        foreach ($others as $other) {
            $other->mergeInto($keep, auth()->user());
        }

        $keep->refresh();
        Flux::toast(variant: 'success', text: "{$others->count()} toodet liidetud: {$keep->name}, laos {$this->rolls($keep->stock_rolls)}.");
        unset($this->materials, $this->stockList, $this->scanned, $this->movements, $this->materialChoices, $this->duplicateGroups, $this->invoice);
    }

    public function openImport(): void
    {
        $this->reset('importText', 'importRows', 'importSkip', 'importInventory', 'importZeroOthers');
        $this->resetValidation('importText');
        Flux::modal('stock-import')->show();
    }

    /** Nimekirja eelvaade: mis läheb olemasolevale tootele, mis tuleb uueks. */
    public function previewImport(): void
    {
        $this->resetValidation('importText');
        $this->importSkip = [];
        $this->importRows = StockListImport::parse(mb_substr($this->importText, 0, 20000));

        if ($this->importRows === []) {
            $this->addError('importText', 'Nimekirjas pole ühtegi rida.');
        }
    }

    public function confirmImport(): void
    {
        $rows = array_values(array_filter(
            $this->importRows,
            fn (array $row) => empty($this->importSkip[$row['line']]) && $row['error'] === null,
        ));

        if ($rows === []) {
            Flux::toast(variant: 'danger', text: 'Kinnitamiseks pole ühtegi korras rida.');

            return;
        }

        try {
            $result = StockListImport::apply($rows, auth()->user(), $this->importInventory, $this->importInventory && $this->importZeroOthers);
        } catch (\RuntimeException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        Flux::modal('stock-import')->close();
        Flux::toast(variant: 'success', text: $this->importInventory
            ? "Inventuur tehtud: {$result['updated']} olemasolevat toodet, {$result['created']} uut"
                .($result['zeroed'] ? ", {$result['zeroed']} nulli" : '')
                .', laoseis muutus '.($result['rolls'] > 0 ? '+' : '').$result['rolls'].' rulli.'
            : "{$result['rolls']} rulli lattu: {$result['updated']} olemasolevat toodet, {$result['created']} uut.");
        $this->reset('importText', 'importRows', 'importSkip', 'importInventory', 'importZeroOthers');
        unset($this->materials, $this->stockList, $this->movements, $this->brands, $this->materialChoices, $this->duplicateGroups,
            $this->typeChoices, $this->colorChoices, $this->templates);
    }

    /** +1 rull lattu või −1 rull kasutusse. */
    public function adjust(int $id, int $change): void
    {
        if (! in_array($change, [1, -1], true)) {
            return;
        }

        $material = Material::findOrFail($id);

        try {
            $material->adjustStock($change, auth()->user(), $change > 0 ? 'Lattu' : 'Kasutusse');
        } catch (\RuntimeException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        Flux::toast(
            variant: 'success',
            text: ($change > 0 ? '+1 lattu' : '−1 kasutusse').": {$material->name}. Laos {$this->rolls($material->stock_rolls)}.",
        );

        unset($this->materials, $this->stockList, $this->scanned, $this->movements);
    }

    /** Mustand on tegelikult juba laos olev toode (nt skannitud eestikeelse värviga). */
    public function mergeDraft(int $draftId): void
    {
        $draft = Material::where('is_draft', true)->findOrFail($draftId);
        $targetId = (int) ($this->mergeInto[$draftId] ?? 0);
        $target = Material::where('is_draft', false)->find($targetId);

        if ($target === null) {
            Flux::toast(variant: 'danger', text: 'Vali toode, millega mustand ühendada.');

            return;
        }

        $name = $draft->name;
        InvoiceImporter::merge($draft, $target, auth()->user());
        unset($this->mergeInto[$draftId]);

        Flux::toast(variant: 'success', text: "{$name} ühendatud tootega {$target->name}.");
        unset($this->materials, $this->stockList, $this->drafts, $this->movements, $this->materialChoices, $this->invoice, $this->duplicateGroups);
    }

    /** Vale mustand ära (ainult kui sellel rulle pole). */
    public function discardDraft(int $draftId): void
    {
        $draft = Material::where('is_draft', true)->findOrFail($draftId);

        if ($draft->stock_rolls > 0) {
            Flux::toast(variant: 'danger', text: "{$draft->name}: laos on rulle. Ühenda see õige tootega või kinnita.");

            return;
        }

        $draft->delete();
        Flux::toast(text: "Mustand {$draft->name} kustutatud.");
        unset($this->drafts, $this->materialChoices, $this->invoice);
    }

    public function closeScanned(): void
    {
        $this->scannedId = null;
    }

    public function rolls(int $count): string
    {
        return $count === 1 ? '1 rull' : "{$count} rulli";
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset([
            'editingId', 'editingDraft', 'purchaseInfo', 'duplicateId', 'attachTo', 'name', 'brand', 'line', 'type', 'color_name', 'color_hex', 'ean', 'roll_grams', 'roll_price',
            'initial_rolls', 'description', 'slicer_filament', 'is_active',
        ]);
        unset($this->editingCodes, $this->duplicateMaterial);
    }
}; ?>

@php
    $swatch = fn (?string $hex) => $hex
        ? '<span class="inline-block size-4 shrink-0 rounded-full ring-1 ring-black/15" style="background-color: '.e($hex).'"></span>'
        : '<span class="inline-block size-4 shrink-0 rounded-full border border-dashed border-pc-rule"></span>';
@endphp

<section class="w-full">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Ladu</flux:heading>
            <flux:subheading>Skanni rulli EAN-kood: uus rull lattu või rull printerisse. Kilohind läheb kalkulaatorisse.</flux:subheading>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button variant="ghost" icon="queue-list" wire:click="openImport">Lisa nimekirjast</flux:button>
            <flux:button variant="ghost" icon="plus" wire:click="create">Lisa ilma koodita</flux:button>
        </div>
    </div>

    {{-- Skanner --}}
    <div class="pc-sheet mb-6 p-4 sm:p-5" x-data="eanScanner">
        <div class="flex flex-wrap items-center gap-3">
            <div class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto">
                <flux:button variant="primary" icon="camera" class="h-12 sm:h-10" x-on:click="start()" x-show="! active">Skanni</flux:button>
                <flux:button variant="filled" icon="x-mark" class="h-12 sm:h-10" x-on:click="stop()" x-show="active" x-cloak>Sulge kaamera</flux:button>
                <label class="inline-flex h-12 cursor-pointer items-center justify-center gap-2 rounded-lg border border-pc-rule bg-white px-4 text-sm font-medium text-zinc-800 hover:bg-zinc-50 sm:h-10">
                    <flux:icon.photo variant="micro" />
                    Pildista kood
                    <input type="file" accept="image/*" capture="environment" class="sr-only" x-on:change="photo($event.target.files[0]); $event.target.value = ''">
                </label>
            </div>

            <form wire:submit="search" class="flex min-w-0 grow gap-2 sm:max-w-sm">
                <flux:input wire:model="code" autocomplete="off" placeholder="või sisesta kood käsitsi" aria-label="Triipkood" class="grow" />
                <flux:button type="submit">Otsi</flux:button>
            </form>
        </div>

        <div wire:ignore x-show="active" x-cloak class="relative mx-auto mt-4 aspect-[4/3] w-full max-w-md overflow-hidden rounded-xl bg-black">
            <video x-ref="video" class="size-full object-cover" autoplay playsinline muted></video>
            <div class="pointer-events-none absolute inset-x-8 top-1/2 h-0.5 -translate-y-1/2 bg-red-500/80"></div>
        </div>
        <p x-show="message" x-text="message" x-cloak class="mt-3 text-sm text-pc-muted"></p>
        @error('code') <p class="mt-3 text-sm text-red-700">{{ $message }}</p> @enderror

        @if ($this->scanned)
            @php $m = $this->scanned; @endphp
            <div class="mt-4 rounded-xl border border-pc-rule bg-pc-canvas p-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        {!! $swatch($m->color_hex) !!}
                        <div class="min-w-0">
                            <p class="font-heading text-lg font-semibold leading-tight text-black">{{ $m->name }}</p>
                            <p class="text-xs text-pc-muted">
                                {{ $m->codesLabel() }} · {{ number_format($m->roll_grams / 1000, $m->roll_grams % 1000 ? 2 : 0, ',', ' ') }} kg rull
                                @if ($m->price_per_kg !== null) · {{ \App\Support\Format::eur($m->price_per_kg) }}/kg @endif
                            </p>
                        </div>
                    </div>
                    <button type="button" wire:click="closeScanned" class="text-pc-muted hover:text-black" aria-label="Sulge">&times;</button>
                </div>

                <p class="mt-4 text-sm text-pc-muted">Laos</p>
                <p class="font-heading text-4xl font-semibold tabular-nums {{ $m->stock_rolls > 0 ? 'text-black' : 'text-red-700' }}">{{ $this->rolls($m->stock_rolls) }}</p>

                <div class="mt-4 grid grid-cols-2 gap-2">
                    <flux:button class="h-12" icon="minus" wire:click="adjust({{ $m->id }}, -1)" :disabled="$m->stock_rolls <= 0">Kasutusse</flux:button>
                    <flux:button variant="primary" class="h-12" icon="plus" wire:click="adjust({{ $m->id }}, 1)">Lattu</flux:button>
                </div>
                <div class="mt-3 flex justify-between text-sm">
                    <button type="button" class="text-pc-muted underline underline-offset-4 hover:text-black" x-on:click="start()">Skanni järgmine</button>
                    <button type="button" class="text-pc-muted underline underline-offset-4 hover:text-black" wire:click="edit({{ $m->id }})">Muuda toodet</button>
                </div>
            </div>
        @endif
    </div>

    @if ($this->materials->whereNull('price_per_kg')->where('is_active', true)->isNotEmpty())
        <flux:callout icon="exclamation-triangle" color="amber" class="mb-6">
            <flux:callout.text>
                Hind puudub: {{ $this->materials->whereNull('price_per_kg')->where('is_active', true)->pluck('name')->join(', ') }}.
            </flux:callout.text>
        </flux:callout>
    @endif

    {{-- Ostuarved --}}
    <div class="pc-sheet mb-6 p-4 sm:p-5" x-data="invoiceUpload">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-heading text-base font-semibold text-black">Ostuarved</h2>
            <span class="text-xs text-pc-muted">Hinnad ja kogused arvelt. PDF loetakse sinu seadmes, serverisse läheb ainult tekst.</span>
        </div>

        <label
            class="mt-3 flex cursor-pointer flex-col items-center justify-center rounded-xl border border-dashed px-4 py-5 text-center text-sm transition-colors"
            :class="dragging ? 'border-pc-700 bg-pc-canvas' : 'border-pc-rule hover:border-zinc-400'"
            x-on:dragover.prevent="dragging = true"
            x-on:dragleave.prevent="dragging = false"
            x-on:drop.prevent="drop($event)"
        >
            <input type="file" accept="application/pdf,.pdf" class="sr-only" x-on:change="load($event.target.files[0]); $event.target.value = ''">
            <span x-show="! busy" class="text-zinc-700">Lohista siia Bambu Labi või Creality arve (PDF) või klõpsa, et fail valida</span>
            <span x-show="busy" x-cloak class="text-zinc-700">Loen arvet…</span>
        </label>
        <p x-show="error" x-text="error" x-cloak class="mt-2 text-sm text-red-700"></p>

        @if ($this->invoice)
            @php $invoice = $this->invoice; @endphp
            <div class="mt-4 rounded-xl border border-pc-rule p-3 sm:p-4">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <p class="font-heading text-base font-semibold text-black">{{ $invoice->supplier }} arve {{ $invoice->invoice_number }}</p>
                        <p class="text-xs text-pc-muted">
                            {{ $invoice->invoice_date?->format('d.m.Y') }}@if ($invoice->order_number) · tellimus {{ $invoice->order_number }}@endif · kokku {{ \App\Support\Format::eur($invoice->total) }}
                            @if ($invoice->received_at) · <span class="text-black">lattu võetud {{ $invoice->received_at->timezone('Europe/Tallinn')->format('d.m H:i') }}</span>
                            @elseif ($invoice->prices_applied_at) · hinnad uuendatud @endif
                        </p>
                    </div>
                    <button type="button" wire:click="closeInvoice" class="text-pc-muted hover:text-black" aria-label="Sulge arve">&times;</button>
                </div>

                <div class="mt-3 overflow-x-auto">
                    <table class="w-full min-w-[36rem] text-sm tabular-nums">
                        <thead>
                            <tr class="border-b border-pc-rule text-left text-xs text-pc-muted">
                                <th class="py-1.5 pe-3 font-medium">Arvel</th>
                                <th class="py-1.5 pe-3 text-right font-medium">Rulle</th>
                                <th class="py-1.5 pe-3 text-right font-medium">€/rull</th>
                                <th class="py-1.5 pe-3 text-right font-medium">€/kg</th>
                                <th class="py-1.5 font-medium">Laos olev toode</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-pc-rule/50">
                            @foreach ($invoice->lines as $line)
                                <tr wire:key="line-{{ $line->id }}">
                                    <td class="py-1.5 pe-3">
                                        <span class="text-black">{{ $line->product }} {{ $line->color }}</span>
                                        <span class="block text-xs text-pc-muted">{{ $line->packaging === 'refill' ? 'täide' : 'rulliga' }}, {{ $line->grams }} g{{ $line->gift ? ', kingitus' : '' }}</span>
                                    </td>
                                    <td class="py-1.5 pe-3 text-right">{{ $line->quantity }}</td>
                                    <td class="py-1.5 pe-3 text-right">{{ $line->gift ? '0' : \App\Support\Format::number($line->unit_cost) }}</td>
                                    <td class="py-1.5 pe-3 text-right">{{ $line->gift ? '–' : \App\Support\Format::number($line->pricePerKg()) }}</td>
                                    <td class="py-1.5">
                                        <select wire:model.live="lineMaterials.{{ $line->id }}" class="w-full min-w-48 rounded-md border border-pc-rule bg-white px-2 py-1.5 text-sm" @disabled($invoice->received_at)>
                                            <option value="">Loo uus toode</option>
                                            @foreach ($this->materialChoices as $choice)
                                                <option value="{{ $choice->id }}">{{ $choice->name }}{{ $choice->is_draft ? ' (kinnitamata)' : ($choice->is_active ? '' : ' (pole kasutusel)') }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="mt-3 text-xs text-pc-muted">
                    Rulli hind on rea lõppsumma jagatud kogusega (soodustus sees, ilma käibemaksuta). Toote kilohind on kõigi ostude keskmine, kingitused välja.
                    Seo iga rida õige laotootega. Kui toodet laos pole, tekib arve põhjal mustand, mille kinnitad allpool.
                </p>

                <div class="mt-3 flex flex-wrap gap-2">
                    <flux:button wire:click="applyInvoice(false)" wire:loading.attr="disabled">Arvesta hinnad, laoseis jääb</flux:button>
                    @unless ($invoice->received_at)
                        <flux:button variant="primary" wire:click="applyInvoice(true)" wire:confirm="Võtta kõik {{ $invoice->lines->sum('quantity') }} rulli lattu? Tee seda ainult siis, kui pakk on kohal ja rulle pole eraldi skannitud." wire:loading.attr="disabled">Võta tellimus lattu ({{ $invoice->lines->sum('quantity') }} rulli)</flux:button>
                    @endunless
                </div>
            </div>
        @elseif ($this->invoices->isNotEmpty())
            <ul class="mt-3 divide-y divide-pc-rule/50 text-sm">
                @foreach ($this->invoices as $item)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <button type="button" wire:click="openInvoice({{ $item->id }})" class="text-left text-black hover:underline">
                            {{ $item->supplier }} {{ $item->invoice_number }}
                            <span class="text-pc-muted">· {{ $item->invoice_date?->format('d.m.Y') }} · {{ $item->lines_count }} rida</span>
                        </button>
                        <span class="text-xs {{ $item->received_at ? 'text-black' : 'text-pc-muted' }}">
                            {{ $item->received_at ? 'lattu võetud' : ($item->prices_applied_at ? 'hinnad uuendatud' : 'üle vaatamata') }}
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    {{-- Arvelt loodud mustandid --}}
    @if ($this->drafts->isNotEmpty())
        <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50/60 p-4 sm:p-5">
            <h2 class="font-heading text-base font-semibold text-black">Kinnitamata tooted ({{ $this->drafts->count() }})</h2>
            <p class="mt-1 text-sm text-zinc-700">Need tooted tekkisid arvelt. Kontrolli ja kinnita need või ühenda juba laos oleva tootega. Kalkulaatoris neid enne kinnitamist ei näe.</p>

            <ul class="mt-3 divide-y divide-amber-200">
                @foreach ($this->drafts as $draft)
                    <li wire:key="draft-{{ $draft->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2.5">
                        <div class="flex min-w-0 grow basis-60 items-center gap-3">
                            {!! $swatch($draft->color_hex) !!}
                            <div class="min-w-0">
                                <p class="truncate text-sm text-black">{{ $draft->name }}</p>
                                <p class="text-xs text-pc-muted">
                                    {{ $draft->supplier_sku }} · {{ $this->rolls($draft->stock_rolls) }}
                                    @if ($draft->price_per_kg !== null) · {{ \App\Support\Format::eur($draft->price_per_kg) }}/kg @endif
                                </p>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:button size="sm" variant="primary" wire:click="edit({{ $draft->id }})">Kontrolli ja kinnita</flux:button>
                            <select wire:model="mergeInto.{{ $draft->id }}" class="max-w-56 rounded-md border border-pc-rule bg-white px-2 py-1.5 text-sm" aria-label="Ühenda tootega">
                                <option value="">või ühenda tootega…</option>
                                @foreach ($this->materials as $choice)
                                    <option value="{{ $choice->id }}">{{ $choice->name }}</option>
                                @endforeach
                            </select>
                            <flux:button size="sm" wire:click="mergeDraft({{ $draft->id }})">Ühenda</flux:button>
                            @if ($draft->stock_rolls === 0)
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="discardDraft({{ $draft->id }})" wire:confirm="Kustutada mustand {{ $draft->name }}?" aria-label="Kustuta mustand" />
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Juba tekkinud topelttooted --}}
    @if ($this->duplicateGroups)
        <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50/60 p-4 sm:p-5">
            <h2 class="font-heading text-base font-semibold text-black">Topelttooted ({{ count($this->duplicateGroups) }})</h2>
            <p class="mt-1 text-sm text-zinc-700">Sama toode on laos mitme reana, tavaliselt erineva karbi koodi tõttu. Vali, milline rida jääb: teiste rullid, koodid ja ostud liidetakse sinna.</p>

            <div class="mt-3 space-y-3">
                @foreach ($this->duplicateGroups as $group)
                    <ul wire:key="dup-{{ $group->first()->id }}" class="divide-y divide-amber-200 rounded-lg border border-amber-200 bg-white/70">
                        @foreach ($group as $item)
                            <li wire:key="dup-item-{{ $item->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-3 py-2">
                                <div class="flex min-w-0 grow basis-56 items-center gap-3">
                                    {!! $swatch($item->color_hex) !!}
                                    <div class="min-w-0">
                                        <p class="truncate text-sm text-black">{{ $item->name }}</p>
                                        <p class="text-xs text-pc-muted">
                                            {{ $this->rolls($item->stock_rolls) }} · {{ $item->codesLabel() }}
                                            · @if ($item->price_per_kg === null)<span class="text-amber-700">hind puudub</span>@else{{ \App\Support\Format::eur($item->price_per_kg) }}/kg @endif
                                        </p>
                                    </div>
                                </div>
                                <flux:button size="sm" wire:click="mergeDuplicates({{ $item->id }})" wire:confirm="Jätta alles {{ $item->name }} ja liita teised selle külge? Rullid, koodid ja ostud liidetakse, teised read kustuvad.">Jäta see, liida teised</flux:button>
                            </li>
                        @endforeach
                    </ul>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Laoseis --}}
    <div class="mb-3 flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <h2 class="font-heading text-base font-semibold text-black">Laoseis</h2>
        <label class="flex items-center gap-2 text-sm text-pc-muted">
            <input type="checkbox" wire:model.live="showInactive" class="size-4 accent-pc-700"> Näita ka kasutusest väljas
        </label>
        <div class="w-full">
            <flux:input wire:model.live.debounce.250ms="filter" icon="magnifying-glass" placeholder="Otsi, nt tpu must või hyper pc" aria-label="Otsi laost" autocomplete="off" clearable />
        </div>
    </div>

    <div class="pc-sheet mb-8 divide-y divide-pc-rule/60">
        @forelse ($this->stockList->groupBy(fn ($m) => $m->type ?: $m->name) as $type => $group)
            <div class="px-4 py-3 sm:px-5">
                <p class="mb-1 text-xs font-medium text-pc-muted">{{ $type }}</p>
                <ul class="divide-y divide-pc-rule/40">
                    @foreach ($group as $material)
                        <li wire:key="material-{{ $material->id }}" @class(['flex flex-wrap items-center gap-x-4 gap-y-2 py-2', 'opacity-50' => ! $material->is_active])>
                            <div class="flex min-w-0 grow basis-56 items-center gap-3">
                                {!! $swatch($material->color_hex) !!}
                                <div class="min-w-0">
                                    <p class="truncate text-sm text-black">
                                        {{ $material->name }}
                                        @unless ($material->is_active) <span class="text-pc-muted">pole kasutusel</span> @endunless
                                    </p>
                                    <p class="text-xs text-pc-muted">
                                        {{ $material->codesLabel() }}
                                        · @if ($material->price_per_kg === null)<span class="text-amber-700">hind puudub</span>@else{{ \App\Support\Format::eur($material->price_per_kg) }}/kg @endif
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center gap-1">
                                <flux:button size="sm" variant="ghost" icon="minus" wire:click="adjust({{ $material->id }}, -1)" :disabled="$material->stock_rolls <= 0" aria-label="Üks rull kasutusse" />
                                <span class="w-16 text-center text-sm tabular-nums {{ $material->stock_rolls > 0 ? 'text-black' : 'text-red-700' }}">{{ $this->rolls($material->stock_rolls) }}</span>
                                <flux:button size="sm" variant="ghost" icon="plus" wire:click="adjust({{ $material->id }}, 1)" aria-label="Üks rull lattu" />
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $material->id }})" aria-label="Muuda" />
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @empty
            <p class="px-5 py-6 text-sm text-pc-muted">
                @if (trim($filter) !== '')
                    „{{ $filter }}“ ei leitud. Proovi lühemat sõna või lisa toode nupuga „Lisa ilma koodita“.
                @else
                    Laos pole veel midagi. Skanni esimese rulli kood.
                @endif
            </p>
        @endforelse
    </div>

    @if ($this->movements->isNotEmpty())
        <h2 class="mb-3 font-heading text-base font-semibold text-black">Viimased muutused</h2>
        <div class="pc-sheet overflow-x-auto">
            <table class="w-full text-sm tabular-nums">
                <tbody class="divide-y divide-pc-rule/60">
                    @foreach ($this->movements as $movement)
                        <tr>
                            <td class="whitespace-nowrap px-4 py-2 text-pc-muted">{{ $movement->created_at->timezone('Europe/Tallinn')->format('d.m H:i') }}</td>
                            <td class="px-4 py-2 text-black">{{ $movement->material?->name }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-right {{ $movement->change > 0 ? 'text-black' : 'text-zinc-600' }}">{{ $movement->change > 0 ? '+'.$movement->change : ($movement->change < 0 ? '−'.abs($movement->change) : 'liidetud') }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-pc-muted">laos {{ $movement->stock_after }}</td>
                            <td class="hidden px-4 py-2 text-pc-muted sm:table-cell">{{ $movement->user?->name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Nimekiri lattu (nt Claude'i koostatud karpide piltidelt) --}}
    <flux:modal name="stock-import" class="w-full md:w-[46rem]">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">Lisa nimekirjast</flux:heading>
                <flux:text class="mt-1">Üks rida = üks toode: tootja; materjal; värv; rulle; rulli kaal; EAN; rulli hind. Kolm viimast võivad puududa. Enne lattu minekut näed eelvaadet.</flux:text>
            </div>

            @if ($importRows === [])
                <div class="grid gap-2 sm:grid-cols-2">
                    <label @class(['flex cursor-pointer gap-2.5 rounded-lg border p-3 text-sm', 'border-pc-700 bg-pc-canvas' => ! $importInventory, 'border-pc-rule' => $importInventory])>
                        <input type="radio" name="import-mode" wire:click="$set('importInventory', false)" @checked(! $importInventory) class="mt-0.5 accent-pc-700">
                        <span><span class="block font-medium text-black">Lisa juurde</span><span class="text-pc-muted">Uus saadetis: rullid lisanduvad laoseisule.</span></span>
                    </label>
                    <label @class(['flex cursor-pointer gap-2.5 rounded-lg border p-3 text-sm', 'border-pc-700 bg-pc-canvas' => $importInventory, 'border-pc-rule' => ! $importInventory])>
                        <input type="radio" name="import-mode" wire:click="$set('importInventory', true)" @checked($importInventory) class="mt-0.5 accent-pc-700">
                        <span><span class="block font-medium text-black">Inventuur</span><span class="text-pc-muted">Riiulid üle loetud: nimekirja kogus saab laoseisuks.</span></span>
                    </label>
                </div>
                <flux:textarea wire:model="importText" rows="10" class="font-mono text-sm" placeholder="Creality; Hyper PC; Transparent; 3; 1 kg&#10;Creality; CR-TPU; Black; 2; 1 kg" aria-label="Nimekiri" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Tühista</flux:button></flux:modal.close>
                    <flux:button variant="primary" wire:click="previewImport">Vaata üle</flux:button>
                </div>
            @else
                @php
                    $activeRows = collect($importRows)->filter(fn ($row) => ! $row['error'] && empty($importSkip[$row['line']]));
                    $groupTotals = $activeRows->groupBy('group')->map(fn ($group) => $group->sum('rolls'))->all();
                    $groupFirst = $activeRows->groupBy('group')->map(fn ($group) => $group->first()['line'])->all();
                @endphp
                @if ($importInventory)
                    @php
                        $notCounted = \App\Support\Stock\StockListImport::notCounted(
                            $activeRows->pluck('match_id')->filter()->unique()->values()->all()
                        );
                    @endphp
                    <div class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-zinc-800">
                        <p>Inventuur: iga toote laoseisuks saab tema ridade summa.</p>
                        @if ($notCounted->isNotEmpty())
                            <label class="mt-2 flex items-start gap-2">
                                <input type="checkbox" wire:model.live="importZeroOthers" class="mt-0.5 size-4 accent-pc-700">
                                <span>
                                    Nulli tooted, mida nimekirjas pole ({{ $notCounted->count() }} toodet, {{ $notCounted->sum('stock_rolls') }} rulli). Tee seda siis, kui kogu ladu on üle loetud.
                                    <span class="mt-1 block text-xs text-pc-muted">{{ $notCounted->map(fn ($m) => $m->name.' ('.$m->stock_rolls.')')->join(', ') }}</span>
                                </span>
                            </label>
                        @endif
                    </div>
                @endif
                <div class="max-h-[55vh] overflow-auto rounded-lg border border-pc-rule">
                    <table class="w-full text-sm tabular-nums">
                        <thead class="sticky top-0 bg-white">
                            <tr class="border-b border-pc-rule text-left text-xs text-pc-muted">
                                <th class="px-3 py-2 font-medium">Toode</th>
                                <th class="px-3 py-2 text-right font-medium">{{ $importInventory ? 'Loetud' : 'Rulle' }}</th>
                                <th class="px-3 py-2 font-medium">Mis juhtub</th>
                                <th class="px-3 py-2 font-medium">Lisa</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-pc-rule/50">
                            @foreach ($importRows as $row)
                                <tr wire:key="import-{{ $row['line'] }}" @class(['opacity-40' => ! empty($importSkip[$row['line']]) || $row['error']])>
                                    <td class="px-3 py-2">
                                        <div class="flex items-center gap-2">
                                            {!! $swatch($row['hex']) !!}
                                            <span class="text-black">{{ $row['name'] }}</span>
                                        </div>
                                        <span class="text-xs text-pc-muted">{{ number_format($row['grams'] / 1000, $row['grams'] % 1000 ? 2 : 0, ',', ' ') }} kg{{ $row['ean'] ? ' · '.$row['ean'] : '' }}{{ $row['price'] ? ' · '.\App\Support\Format::eur($row['price']).'/rull' : '' }}</span>
                                    </td>
                                    <td class="px-3 py-2 text-right">{{ $importInventory ? '' : '+' }}{{ $row['rolls'] }}</td>
                                    <td class="px-3 py-2">
                                        @if ($row['error'])
                                            <span class="text-red-700">{{ $row['error'] }}</span>
                                        @elseif ($importInventory && ($groupFirst[$row['group']] ?? null) !== $row['line'])
                                            loetakse kokku reaga {{ $groupFirst[$row['group']] }}
                                        @elseif ($importInventory)
                                            {{ $row['match_name'] ? 'olemas' : 'uus toode' }}: laos {{ $row['current'] }} →
                                            <span class="font-medium text-black">{{ $groupTotals[$row['group']] ?? $row['rolls'] }}</span>
                                        @elseif ($row['match_name'])
                                            olemas: <span class="text-black">{{ $row['match_name'] }}</span>
                                        @elseif ($row['same_as'] ?? null)
                                            sama uus toode, mis rida {{ $row['same_as'] }}
                                        @else
                                            <span class="text-pc-700">uus toode</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">
                                        @unless ($row['error'])
                                            <input type="checkbox" class="size-4 accent-pc-700" aria-label="Lisa see rida"
                                                @checked(empty($importSkip[$row['line']]))
                                                wire:click="$set('importSkip.{{ $row['line'] }}', {{ empty($importSkip[$row['line']]) ? 'true' : 'false' }})">
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @php
                    $okRows = collect($importRows)->filter(fn ($row) => ! $row['error'] && empty($importSkip[$row['line']]));
                @endphp
                <p class="text-sm text-pc-muted">
                    {{ $importInventory ? 'Loetud' : 'Lattu' }} {{ $okRows->sum('rolls') }} rulli: {{ $okRows->whereNotNull('match_id')->count() }} olemasolevat toodet, {{ $okRows->whereNull('match_id')->whereNull('same_as')->count() }} uut.
                    Uutel toodetel on hind puudu, kui nimekirjas seda polnud. Hinna saad hiljem arvelt või toote juurest.
                </p>

                <div class="flex flex-wrap justify-end gap-2">
                    <flux:button variant="ghost" wire:click="$set('importRows', [])">Muuda nimekirja</flux:button>
                    <flux:button variant="primary" wire:click="confirmImport" :disabled="$okRows->isEmpty()">{{ $importInventory ? 'Kinnita inventuur' : 'Kinnita ja võta lattu' }}</flux:button>
                </div>
            @endif

            @error('importText') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
        </div>
    </flux:modal>

    {{-- Toote vorm: uus kood, käsitsi lisamine või muutmine --}}
    <flux:modal name="material-form" class="w-full md:w-[34rem]">
        <form wire:submit="save" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ $editingDraft ? 'Kontrolli ja kinnita toode' : ($editingId ? 'Muuda toodet' : ($ean !== '' ? 'Uus toode' : 'Lisa toode')) }}</flux:heading>
                @if ($editingDraft)
                    <flux:text class="mt-1">Toode tekkis ostuarvelt. Kontrolli nimi, värv ja hind, lisa triipkood, kui see on sul käepärast, ja salvesta.</flux:text>
                @endif
                @if (! $editingId && $ean !== '')
                    <flux:text class="mt-1">Koodi {{ $ean }} pole veel laos. Täida andmed üks kord, edaspidi tunneb rakendus selle ära.</flux:text>
                @endif
            </div>

            @if (! $editingId && $ean !== '' && $this->materials->isNotEmpty())
                <div class="rounded-lg border border-pc-rule bg-pc-canvas p-3">
                    <p class="text-sm text-black">Kas see on laos oleva toote teine kood?</p>
                    <p class="mt-0.5 text-xs text-pc-muted">Samal filamendil võib olla mitu koodi, näiteks rulliga ja täitepakk või uus pakend.</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <select wire:model="attachTo" class="min-w-0 grow rounded-md border border-pc-rule bg-white px-2 py-1.5 text-sm" aria-label="Laos olev toode">
                            <option value="">Vali toode…</option>
                            @foreach ($this->materials as $choice)
                                <option value="{{ $choice->id }}">{{ $choice->name }}</option>
                            @endforeach
                        </select>
                        <flux:button size="sm" type="button" wire:click="attachCode">Lisa kood sellele tootele</flux:button>
                    </div>
                    <flux:error name="attachTo" />
                </div>
            @endif

            @if ($this->duplicateMaterial)
                @php $dup = $this->duplicateMaterial; @endphp
                <div class="rounded-lg border border-amber-300 bg-amber-50 p-3">
                    <p class="text-sm text-black">Sama toode on juba laos: <span class="font-medium">{{ $dup->name }}</span> ({{ $this->rolls($dup->stock_rolls) }}). Topelttooteid ei tehta.</p>
                    <div class="mt-2">
                        <flux:button size="sm" variant="primary" type="button" wire:click="useDuplicate">
                            @if ($editingDraft) Ühenda tootega {{ $dup->name }}
                            @elseif ($editingId) Liida tootega {{ $dup->name }}
                            @elseif ($ean !== '') Lisa kood ja rullid tootele {{ $dup->name }}
                            @else Lisa rullid tootele {{ $dup->name }}
                            @endif
                        </flux:button>
                    </div>
                </div>
            @endif

            @if (! $editingId && $this->templates->isNotEmpty())
                <div>
                    <p class="text-xs text-pc-muted">Sarnane toode laos: vali, siis muuda ainult värvi</p>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        @foreach ($this->templates as $template)
                            <button
                                type="button"
                                wire:key="template-{{ $template->id }}"
                                wire:click="useTemplate({{ $template->id }})"
                                @class([
                                    'rounded-full border px-3 py-1.5 text-sm',
                                    'border-pc-700 bg-pc-canvas text-black' => mb_strtolower($brand) === mb_strtolower((string) $template->brand) && mb_strtolower($type) === mb_strtolower((string) $template->type) && (int) $roll_grams === $template->roll_grams,
                                    'border-pc-rule text-zinc-700 hover:border-zinc-400' => ! (mb_strtolower($brand) === mb_strtolower((string) $template->brand) && mb_strtolower($type) === mb_strtolower((string) $template->type) && (int) $roll_grams === $template->roll_grams),
                                ])
                            >
                                {{ $template->brand }} {{ $template->type }}@if ($template->roll_grams !== 1000) <span class="text-pc-muted">{{ $template->roll_grams }} g</span>@endif
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model.live.debounce.300ms="brand" label="Tootja" placeholder="nt Bambu, eSun" list="material-brands" autocomplete="off" />
                <flux:input wire:model.live.debounce.300ms="type" label="Materjal" placeholder="nt PETG, PETG HF, PLA Matte" list="material-types" autocomplete="off" required />
            </div>

            <div>
                <div class="flex items-end gap-3">
                    <flux:input wire:model.live.debounce.300ms="color_name" label="Värv" placeholder="kirjuta, nt must, tumehall, Jade" list="material-colors" autocomplete="off" class="grow" />
                    <span class="mb-2 inline-block size-8 shrink-0 rounded-full ring-1 ring-black/15 {{ $color_hex ? '' : 'border border-dashed border-pc-rule ring-0' }}" style="{{ $color_hex ? 'background-color: '.e($color_hex) : '' }}" title="{{ $color_hex ?: 'toon valimata' }}"></span>
                </div>

                @if ($this->colorOptions)
                    <p class="mt-3 text-xs text-pc-muted">Vali tootja värv, siis tuleb toon tootja andmetest:</p>
                    <div class="mt-1.5 grid max-h-56 gap-1 overflow-y-auto sm:grid-cols-2">
                        @foreach ($this->colorOptions as $i => $option)
                            <button
                                type="button"
                                wire:key="color-{{ $i }}-{{ $option['hex'] }}"
                                wire:click="pickColor({{ $i }})"
                                @class([
                                    'flex min-h-11 items-center gap-2.5 rounded-lg border px-2.5 text-left text-sm',
                                    'border-pc-700 bg-pc-canvas' => strcasecmp($option['color'], $color_name) === 0 && $option['hex'] === $color_hex,
                                    'border-pc-rule hover:border-zinc-400' => ! (strcasecmp($option['color'], $color_name) === 0 && $option['hex'] === $color_hex),
                                ])
                            >
                                <span class="inline-block size-6 shrink-0 rounded-full ring-1 ring-black/15" style="background-color: {{ $option['hex'] }}"></span>
                                <span class="min-w-0">
                                    <span class="block truncate text-black">{{ $option['color'] }}</span>
                                    <span class="block truncate text-xs text-pc-muted">{{ trim($option['material'].' '.$option['line']) }}</span>
                                </span>
                            </button>
                        @endforeach
                    </div>
                @elseif (trim($brand) !== '' && trim($type) !== '')
                    <p class="mt-2 text-xs text-pc-muted">Tootja nimekirjas sobivat värvi ei leitud. Vali toon käsitsi.</p>
                @endif

                <details class="mt-2 text-sm" @if ($color_hex && ! $this->colorOptions) open @endif>
                    <summary class="cursor-pointer text-pc-muted">Vali toon käsitsi</summary>
                    <div class="mt-2 flex items-center gap-2">
                        <input type="color" wire:model="color_hex" class="h-10 w-14 cursor-pointer rounded-md border border-pc-rule bg-white p-1" aria-label="Värvitoon">
                        <span class="text-xs text-pc-muted">ainult siis, kui tootja nimekirjas värvi pole</span>
                    </div>
                    <flux:error name="color_hex" />
                </details>
            </div>

            @if ($brand === '')
                <flux:input wire:model="name" label="Nimi" description="Tootja puudumisel. Tootjaga tooted saavad nime tootjast, materjalist ja värvist." />
            @endif

            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="roll_grams" label="Rulli kaal, g" type="number" min="100" step="1" required />
                <flux:input wire:model="roll_price" label="Rulli hind km-ta, €" type="number" min="0" step="0.01" :disabled="$purchaseInfo !== ''" />
                @unless ($editingId)
                    <flux:input wire:model="initial_rolls" label="Rulle lattu" type="number" min="0" step="1" required />
                @endunless
            </div>

            @if ($purchaseInfo !== '')
                <p class="-mt-3 text-xs text-pc-muted">{{ $purchaseInfo }}</p>
            @endif

            @if ($editingId)
                <div>
                    <p class="text-sm font-medium text-zinc-800">Triipkoodid</p>
                    @if ($this->editingCodes->isNotEmpty())
                        <ul class="mt-1.5 flex flex-wrap gap-1.5">
                            @foreach ($this->editingCodes as $barcode)
                                <li wire:key="code-{{ $barcode->id }}" class="inline-flex items-center gap-1 rounded-md border border-pc-rule bg-white py-0.5 ps-2 pe-1 text-sm tabular-nums">
                                    {{ $barcode->ean }}
                                    <button type="button" wire:click="removeCode({{ $barcode->id }})" wire:confirm="Eemaldada kood {{ $barcode->ean }}?" class="px-1 text-pc-muted hover:text-red-700" aria-label="Eemalda kood {{ $barcode->ean }}">&times;</button>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-1 text-xs text-pc-muted">Koodi pole.</p>
                    @endif
                    <flux:input wire:model="ean" class="mt-2" placeholder="lisa kood, nt täitepaki või uue pakendi kood" aria-label="Lisa triipkood" />
                    <flux:error name="ean" />
                </div>
            @else
                <flux:input wire:model="ean" label="Triipkood" placeholder="EAN või tootja kood, tühi kui koodi pole" />
            @endif

            <flux:input wire:model="description" label="Kasutusala" placeholder="nt välistingimused, autod" list="material-descriptions" autocomplete="off" />

            @if ($this->slicerFilaments)
                <flux:select wire:model="slicer_filament" label="Bambu filament" description="Selle profiiliga slice'itakse Bambu printeritel. Creality ja Sovol kasutavad profiili „Generic {{ $type ?: 'materjal' }}“.">
                    <flux:select.option value="">Generic {{ $type ?: 'materjal' }}</flux:select.option>
                    @foreach ($this->slicerFilaments as $filament)
                        <flux:select.option :value="$filament">{{ $filament }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            @if ($editingId)
                <flux:checkbox wire:model="is_active" label="Kasutusel (kalkulaatoris valitav)" />
            @endif

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Tühista</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">{{ $editingDraft ? 'Kinnita' : 'Salvesta' }}</flux:button>
            </div>
        </form>

        <datalist id="material-types">
            @foreach ($this->typeChoices as $option)
                <option value="{{ $option }}"></option>
            @endforeach
        </datalist>
        <datalist id="material-colors">
            @foreach ($this->colorChoices as $option)
                <option value="{{ $option }}"></option>
            @endforeach
        </datalist>
        <datalist id="material-descriptions">
            @foreach ($this->descriptionChoices as $option)
                <option value="{{ $option }}"></option>
            @endforeach
        </datalist>
        <datalist id="material-brands">
            @foreach ($this->brands as $option)
                <option value="{{ $option }}"></option>
            @endforeach
        </datalist>
    </flux:modal>
</section>
