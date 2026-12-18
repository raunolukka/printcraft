<?php

use App\Models\Material;
use App\Support\Slicer\Slicer;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Materjalid')] class extends Component {
    public ?int $editingId = null;

    public string $name = '';
    public string $description = '';
    public string $slicer_filament = '';
    public string $price_per_kg = '';
    public bool $out_of_stock = false;
    public bool $is_active = true;

    #[Computed]
    public function materials()
    {
        return Material::query()->orderByDesc('is_active')->orderBy('name')->get();
    }

    /**
     * Bambu Studio filamendid valikuks.
     *
     * @return list<string>
     */
    #[Computed]
    public function slicerFilaments(): array
    {
        return Slicer::make(Slicer::BAMBU)->filamentBases();
    }

    public function create(): void
    {
        $this->resetForm();
        Flux::modal('material-form')->show();
    }

    public function edit(int $id): void
    {
        $material = Material::findOrFail($id);

        $this->resetValidation();
        $this->editingId = $material->id;
        $this->name = $material->name;
        $this->description = (string) $material->description;
        $this->slicer_filament = (string) $material->slicer_filament;
        $this->price_per_kg = (string) $material->price_per_kg;
        $this->out_of_stock = $material->out_of_stock;
        $this->is_active = $material->is_active;

        Flux::modal('material-form')->show();
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('materials', 'name')->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:255'],
            'slicer_filament' => ['nullable', 'string', 'max:100'],
            'price_per_kg' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'out_of_stock' => ['boolean'],
            'is_active' => ['boolean'],
        ], attributes: [
            'name' => 'nimi',
            'description' => 'kasutusala',
            'price_per_kg' => 'hind €/kg',
        ]);

        foreach (['description', 'slicer_filament', 'price_per_kg'] as $field) {
            if ($data[$field] === '') {
                $data[$field] = null;
            }
        }

        if ($this->editingId) {
            Material::findOrFail($this->editingId)->update($data);
        } else {
            Material::create($data);
        }

        Flux::modal('material-form')->close();
        Flux::toast(variant: 'success', text: $this->editingId ? 'Materjal salvestatud.' : 'Materjal lisatud.');

        $this->resetForm();
        unset($this->materials);
    }

    /**
     * Linnuke tabelis: materjal on laost otsas / jälle olemas.
     */
    public function toggleStock(int $id): void
    {
        $material = Material::findOrFail($id);
        $material->update(['out_of_stock' => ! $material->out_of_stock]);

        Flux::toast(text: $material->out_of_stock ? "{$material->name}: pole laos." : "{$material->name}: laos olemas.");

        unset($this->materials);
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'description', 'slicer_filament', 'price_per_kg', 'out_of_stock', 'is_active']);
    }
}; ?>

<section class="w-full">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Materjalid</flux:heading>
            <flux:subheading>Materjali hind €/kg läheb kalkulaatorisse. Hiljem arvutatakse see lao vastuvõttude keskmisest.</flux:subheading>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">Lisa materjal</flux:button>
    </div>

    @if ($this->materials->whereNull('price_per_kg')->where('is_active', true)->isNotEmpty())
        <flux:callout icon="exclamation-triangle" color="amber" class="mb-6">
            <flux:callout.text>
                Hind puudub: {{ $this->materials->whereNull('price_per_kg')->where('is_active', true)->pluck('name')->join(', ') }}.
            </flux:callout.text>
        </flux:callout>
    @endif

    <div class="pc-sheet overflow-x-auto px-5">
    <flux:table>
        <flux:table.columns>
            <flux:table.column>Materjal</flux:table.column>
            <flux:table.column>Kasutusala</flux:table.column>
            <flux:table.column>Bambu filament</flux:table.column>
            <flux:table.column align="end">Hind €/kg</flux:table.column>
            <flux:table.column align="center">Pole laos</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->materials as $material)
                <flux:table.row :key="$material->id" :class="$material->is_active ? '' : 'opacity-50'">
                    <flux:table.cell variant="strong">
                        {{ $material->name }}
                        @unless ($material->is_active)
                            <span class="ms-2 font-normal text-pc-muted">pole kasutusel</span>
                        @endunless
                        @if ($material->out_of_stock)
                            <span class="ms-2 font-normal text-red-700">pole laos</span>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $material->description ?? '–' }}</flux:table.cell>
                    <flux:table.cell>{{ $material->slicer_filament ?? '–' }}</flux:table.cell>
                    <flux:table.cell align="end">
                        @if ($material->price_per_kg === null)
                            <span class="text-amber-700">hind puudub</span>
                        @else
                            {{ \App\Support\Format::eur($material->price_per_kg) }}
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="center">
                        <input
                            type="checkbox"
                            class="size-4 cursor-pointer accent-pc-700 dark:accent-pc-lavender"
                            @checked($material->out_of_stock)
                            wire:click="toggleStock({{ $material->id }})"
                            aria-label="{{ $material->name }} pole laos"
                        />
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $material->id }})">Muuda</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6">Materjale pole veel lisatud.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
    </div>

    <flux:modal name="material-form" class="w-full md:w-[30rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? 'Muuda materjali' : 'Lisa materjal' }}</flux:heading>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="name" label="Nimi" placeholder="nt PETG" required />
                <flux:input wire:model="price_per_kg" label="Hind (€/kg)" type="number" step="0.01" min="0" />
            </div>

            <flux:input wire:model="description" label="Kasutusala" placeholder="nt välistingimused, autod" />

            @if ($this->slicerFilaments)
                <flux:select wire:model="slicer_filament" label="Bambu filament" description="Selle profiiliga slice'ib server Bambu printeritel. Creality ja Sovol kasutavad OrcaSlicer'i profiili „Generic {{ $name ?: 'nimi' }}“.">
                    <flux:select.option value="">Puudub</flux:select.option>
                    @foreach ($this->slicerFilaments as $filament)
                        <flux:select.option :value="$filament">{{ $filament }}</flux:select.option>
                    @endforeach
                </flux:select>
            @else
                <flux:input wire:model="slicer_filament" label="Bambu filament" placeholder="Bambu PETG Basic" />
            @endif

            <div class="flex flex-wrap gap-6">
                <flux:checkbox wire:model="out_of_stock" label="Pole laos" />
                <flux:checkbox wire:model="is_active" label="Kasutusel" />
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
