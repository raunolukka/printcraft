<?php

use App\Models\PricingSetting;
use App\Models\Printer;
use App\Support\Slicer\Slicer;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Printerid')] class extends Component {
    public ?int $editingId = null;

    public string $name = '';
    public string $model = '';
    public string $slicer_engine = '';
    public string $slicer_profile = '';
    public string $purchase_price = '';
    public string $extra_costs = '0';
    public string $annual_maintenance = '0';
    public string $lifetime_years = '3';
    public string $utilization_percent = '50';
    public string $power_watts = '200';
    public string $build_x = '';
    public string $build_y = '';
    public string $build_z = '';
    public string $notes = '';
    public bool $is_active = true;

    /**
     * Valitud slicer'i printeriprofiilid (tühi, kui programmi profiile ei leitud).
     *
     * @return list<string>
     */
    #[Computed]
    public function slicerMachines(): array
    {
        if (! array_key_exists($this->slicer_engine, Slicer::ENGINES)) {
            return [];
        }

        return Slicer::make($this->slicer_engine)->machines();
    }

    public function updatedSlicerEngine(): void
    {
        if ($this->slicer_engine === '') {
            $this->slicer_profile = '';
        }
    }

    #[Computed]
    public function printers()
    {
        return Printer::query()->orderByDesc('is_active')->orderBy('name')->get();
    }

    #[Computed]
    public function setting(): PricingSetting
    {
        return PricingSetting::current();
    }

    /**
     * Tunnihinna eelvaade vormis, arvutatakse sisestatud väärtustest.
     */
    #[Computed]
    public function previewRate(): ?float
    {
        if (! is_numeric($this->purchase_price)) {
            return null;
        }

        $printer = new Printer([
            'purchase_price' => $this->purchase_price,
            'extra_costs' => is_numeric($this->extra_costs) ? $this->extra_costs : 0,
            'annual_maintenance' => is_numeric($this->annual_maintenance) ? $this->annual_maintenance : 0,
            'lifetime_years' => is_numeric($this->lifetime_years) ? $this->lifetime_years : 0,
            'utilization_percent' => is_numeric($this->utilization_percent) ? $this->utilization_percent : 0,
            'power_watts' => is_numeric($this->power_watts) ? (int) $this->power_watts : 0,
        ]);

        return $printer->hourlyRate($this->setting);
    }

    public function create(): void
    {
        $this->resetForm();
        Flux::modal('printer-form')->show();
    }

    public function edit(int $id): void
    {
        $printer = Printer::findOrFail($id);

        $this->resetValidation();
        $this->editingId = $printer->id;
        $this->name = $printer->name;
        $this->model = (string) $printer->model;
        $this->slicer_engine = (string) $printer->slicer_engine;
        $this->slicer_profile = (string) $printer->slicer_profile;
        $this->purchase_price = (string) $printer->purchase_price;
        $this->extra_costs = (string) $printer->extra_costs;
        $this->annual_maintenance = (string) $printer->annual_maintenance;
        $this->lifetime_years = (string) $printer->lifetime_years;
        $this->utilization_percent = (string) $printer->utilization_percent;
        $this->power_watts = (string) $printer->power_watts;
        $this->build_x = (string) $printer->build_x;
        $this->build_y = (string) $printer->build_y;
        $this->build_z = (string) $printer->build_z;
        $this->notes = (string) $printer->notes;
        $this->is_active = $printer->is_active;

        Flux::modal('printer-form')->show();
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'slicer_engine' => ['nullable', 'in:'.implode(',', array_keys(Slicer::ENGINES))],
            'slicer_profile' => ['nullable', 'required_with:slicer_engine', 'string', 'max:150'],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'extra_costs' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'annual_maintenance' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'lifetime_years' => ['required', 'numeric', 'gt:0', 'max:50'],
            'utilization_percent' => ['required', 'numeric', 'gt:0', 'max:100'],
            'power_watts' => ['required', 'integer', 'min:0', 'max:10000'],
            'build_x' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'build_y' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'build_z' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ], attributes: [
            'name' => 'nimi',
            'model' => 'mudel',
            'slicer_engine' => 'slicer',
            'slicer_profile' => 'printeri profiil',
            'purchase_price' => 'ostuhind',
            'extra_costs' => 'lisakulud',
            'annual_maintenance' => 'hoolduskulu aastas',
            'lifetime_years' => 'eluiga',
            'utilization_percent' => 'hõivatus',
            'power_watts' => 'võimsus',
            'build_x' => 'tööala X',
            'build_y' => 'tööala Y',
            'build_z' => 'tööala Z',
            'notes' => 'märkused',
        ]);

        // Tühjad väljad andmebaasi NULL-ina
        foreach (['model', 'slicer_engine', 'slicer_profile', 'purchase_price', 'build_x', 'build_y', 'build_z', 'notes'] as $field) {
            if ($data[$field] === '') {
                $data[$field] = null;
            }
        }

        if ($this->editingId) {
            Printer::findOrFail($this->editingId)->update($data);
        } else {
            Printer::create($data);
        }

        Flux::modal('printer-form')->close();
        Flux::toast(variant: 'success', text: $this->editingId ? 'Printer salvestatud.' : 'Printer lisatud.');

        $this->resetForm();
        unset($this->printers);
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset([
            'editingId', 'name', 'model', 'slicer_engine', 'slicer_profile', 'purchase_price', 'extra_costs', 'annual_maintenance',
            'lifetime_years', 'utilization_percent', 'power_watts', 'build_x', 'build_y', 'build_z',
            'notes', 'is_active',
        ]);
    }
}; ?>

<section class="w-full">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Printerid</flux:heading>
            <flux:subheading>Tunnihind arvutatakse ostuhinnast, elueast, hõivatusest ja elektrikulust.</flux:subheading>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">Lisa printer</flux:button>
    </div>

    @if ($this->printers->whereNull('purchase_price')->where('is_active', true)->isNotEmpty())
        <flux:callout icon="exclamation-triangle" color="amber" class="mb-6">
            <flux:callout.text>
                {{ $this->printers->whereNull('purchase_price')->where('is_active', true)->count() }} printeril on ostuhind sisestamata. Nende tunnihinda ei saa arvutada.
            </flux:callout.text>
        </flux:callout>
    @endif

    <div class="pc-sheet overflow-x-auto px-5">
    <flux:table>
        <flux:table.columns>
            <flux:table.column>Nimi</flux:table.column>
            <flux:table.column>Tööala (mm)</flux:table.column>
            <flux:table.column align="end">Ostuhind</flux:table.column>
            <flux:table.column align="end">Eluiga</flux:table.column>
            <flux:table.column align="end">Hõivatus</flux:table.column>
            <flux:table.column align="end">Võimsus</flux:table.column>
            <flux:table.column align="end">Tunnihind</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->printers as $printer)
                @php($rate = $printer->hourlyRate($this->setting))
                <flux:table.row :key="$printer->id" :class="$printer->is_active ? '' : 'opacity-50'">
                    <flux:table.cell variant="strong">
                        {{ $printer->name }}
                        @unless ($printer->is_active)
                            <span class="ms-2 font-normal text-pc-muted">pole kasutusel</span>
                        @endunless
                    </flux:table.cell>
                    <flux:table.cell>{{ $printer->buildVolumeLabel() ?? '–' }}</flux:table.cell>
                    <flux:table.cell align="end">{{ \App\Support\Format::eur($printer->purchase_price) }}</flux:table.cell>
                    <flux:table.cell align="end">{{ \App\Support\Format::number($printer->lifetime_years, 1) }} a</flux:table.cell>
                    <flux:table.cell align="end">{{ \App\Support\Format::number($printer->utilization_percent, 0) }} %</flux:table.cell>
                    <flux:table.cell align="end">{{ $printer->power_watts }} W</flux:table.cell>
                    <flux:table.cell align="end">
                        @if ($rate === null)
                            <span class="text-amber-700">hind puudub</span>
                        @else
                            <span class="font-medium">{{ \App\Support\Format::eur($rate, 2) }}/h</span>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $printer->id }})">Muuda</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="8">Printereid pole veel lisatud.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
    </div>

    <flux:modal name="printer-form" class="w-full md:w-[36rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? 'Muuda printerit' : 'Lisa printer' }}</flux:heading>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="name" label="Nimi" required />
                <flux:input wire:model="model" label="Mudel" />
            </div>

            <div class="grid gap-4 sm:grid-cols-[12rem_minmax(0,1fr)]">
                <flux:select wire:model.live="slicer_engine" label="Slicer">
                    <flux:select.option value="">Puudub</flux:select.option>
                    @foreach (\App\Support\Slicer\Slicer::ENGINES as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                @if ($slicer_engine === '')
                    <p class="self-end pb-2 text-sm text-pc-muted">Ilma slicer'ita saab hinna arvutada ainult viilutatud failist või käsitsi.</p>
                @elseif ($this->slicerMachines)
                    <flux:select wire:model="slicer_profile" label="Printeri profiil" placeholder="Vali profiil">
                        @foreach ($this->slicerMachines as $machine)
                            <flux:select.option :value="$machine">{{ $machine }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @else
                    <flux:input wire:model="slicer_profile" label="Printeri profiil" placeholder="näiteks Creality K2 Plus 0.4 nozzle" description="Programmi profiile ei leitud, kirjuta nimi käsitsi." />
                @endif
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model.live.blur="purchase_price" label="Ostuhind (€)" type="number" step="0.01" min="0" />
                <flux:input wire:model.live.blur="extra_costs" label="Lisakulud (€)" type="number" step="0.01" min="0" />
                <flux:input wire:model.live.blur="annual_maintenance" label="Hooldus aastas (€)" type="number" step="0.01" min="0" />
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model.live.blur="lifetime_years" label="Eluiga (aastat)" type="number" step="0.5" min="0" />
                <flux:input wire:model.live.blur="utilization_percent" label="Hõivatus (%)" type="number" step="1" min="0" max="100" />
                <flux:input wire:model.live.blur="power_watts" label="Keskmine võimsus (W)" type="number" step="1" min="0" />
            </div>

            <div>
                <flux:label>Tööala X × Y × Z (mm)</flux:label>
                <div class="mt-2 grid grid-cols-3 gap-4">
                    <flux:input wire:model="build_x" type="number" step="1" min="1" placeholder="X" />
                    <flux:input wire:model="build_y" type="number" step="1" min="1" placeholder="Y" />
                    <flux:input wire:model="build_z" type="number" step="1" min="1" placeholder="Z" />
                </div>
                <flux:error name="build_x" />
                <flux:error name="build_y" />
                <flux:error name="build_z" />
            </div>

            <flux:textarea wire:model="notes" label="Märkused" rows="2" />

            <flux:checkbox wire:model="is_active" label="Kasutusel" />

            <div class="rounded-xl bg-zinc-100 px-4 py-3 dark:bg-pc-900">
                <flux:text>
                    Tunnihind:
                    <span class="font-heading text-base font-semibold text-zinc-900 dark:text-pc-lavender">
                        {{ $this->previewRate === null ? 'sisesta ostuhind' : \App\Support\Format::eur($this->previewRate).'/h' }}
                    </span>
                </flux:text>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Tühista</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Salvesta</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
