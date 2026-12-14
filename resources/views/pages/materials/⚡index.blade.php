<?php

use App\Models\Material;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Materjalid')] class extends Component {
    public ?int $editingId = null;

    public string $name = '';
    public string $description = '';
    public string $price_per_kg = '';
    public bool $is_active = true;

    #[Computed]
    public function materials()
    {
        return Material::query()->orderByDesc('is_active')->orderBy('name')->get();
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
        $this->price_per_kg = (string) $material->price_per_kg;
        $this->is_active = $material->is_active;

        Flux::modal('material-form')->show();
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('materials', 'name')->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:255'],
            'price_per_kg' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'is_active' => ['boolean'],
        ], attributes: [
            'name' => 'nimi',
            'description' => 'kasutusala',
            'price_per_kg' => 'hind €/kg',
        ]);

        foreach (['description', 'price_per_kg'] as $field) {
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

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'description', 'price_per_kg', 'is_active']);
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

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Materjal</flux:table.column>
            <flux:table.column>Kasutusala</flux:table.column>
            <flux:table.column align="end">Hind €/kg</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->materials as $material)
                <flux:table.row :key="$material->id" :class="$material->is_active ? '' : 'opacity-50'">
                    <flux:table.cell variant="strong">
                        {{ $material->name }}
                        @unless ($material->is_active)
                            <flux:badge size="sm" class="ms-2">Pole kasutusel</flux:badge>
                        @endunless
                    </flux:table.cell>
                    <flux:table.cell>{{ $material->description ?? '–' }}</flux:table.cell>
                    <flux:table.cell align="end">
                        @if ($material->price_per_kg === null)
                            <flux:badge size="sm" color="amber">Hind puudub</flux:badge>
                        @else
                            {{ \App\Support\Format::eur($material->price_per_kg) }}
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $material->id }})">Muuda</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4">Materjale pole veel lisatud.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="material-form" class="w-full md:w-[30rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? 'Muuda materjali' : 'Lisa materjal' }}</flux:heading>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="name" label="Nimi" placeholder="nt PETG" required />
                <flux:input wire:model="price_per_kg" label="Hind (€/kg)" type="number" step="0.01" min="0" />
            </div>

            <flux:input wire:model="description" label="Kasutusala" placeholder="nt välistingimused, autod" />

            <flux:checkbox wire:model="is_active" label="Kasutusel" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Tühista</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Salvesta</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
