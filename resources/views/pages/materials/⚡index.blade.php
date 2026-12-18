<?php

use App\Models\Material;
use App\Models\StockMovement;
use App\Support\Format;
use App\Support\Slicer\Slicer;
use App\Support\Stock\Ean;
use App\Support\Stock\FilamentCatalog;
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

    public ?int $editingId = null;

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
            ->when(! $this->showInactive, fn ($q) => $q->where('is_active', true))
            ->orderByDesc('is_active')
            ->orderByRaw('coalesce(type, name)')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function scanned(): ?Material
    {
        return $this->scannedId ? Material::find($this->scannedId) : null;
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
            $this->addError('code', 'Kood „'.mb_substr(trim($code), 0, 30).'“ ei ole korrektne EAN-kood. Proovi uuesti või sisesta käsitsi.');

            return;
        }

        $this->code = '';
        $material = Material::where('ean', $ean)->first();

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
        $this->editingId = $material->id;
        $this->name = $material->name;
        $this->brand = (string) $material->brand;
        $this->line = (string) $material->line;
        $this->type = (string) $material->type;
        $this->color_name = (string) $material->color_name;
        $this->color_hex = (string) $material->color_hex;
        $this->ean = (string) $material->ean;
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
            $this->addError('ean', 'EAN-kood ei ole korrektne (8 või 13 numbrit, viimane on kontrollnumber).');

            return;
        }

        $this->ean = (string) $ean;

        $data = $this->validate([
            'brand' => ['nullable', 'string', 'max:60'],
            'line' => ['nullable', 'string', 'max:60'],
            'name' => $this->brand === ''
                ? ['required', 'string', 'max:50', Rule::unique('materials', 'name')->ignore($this->editingId)]
                : ['nullable'],
            'type' => ['required', 'string', 'max:30'],
            'color_name' => ['nullable', 'string', 'max:40'],
            'color_hex' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'ean' => ['nullable', Rule::unique('materials', 'ean')->ignore($this->editingId)],
            'roll_grams' => ['required', 'integer', 'min:100', 'max:10000'],
            'roll_price' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'initial_rolls' => ['required', 'integer', 'min:0', 'max:200'],
            'description' => ['nullable', 'string', 'max:255'],
            'slicer_filament' => ['nullable', 'string', 'max:100'],
            'is_active' => ['boolean'],
        ], [
            'ean.unique' => 'Selle EAN-koodiga toode on juba laos.',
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
            'ean' => $data['ean'] ?: null,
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

        if ($this->editingId) {
            $material = Material::findOrFail($this->editingId);
            $material->update($attributes);
        } else {
            $material = Material::create($attributes);
            if ((int) $data['initial_rolls'] > 0) {
                $material->adjustStock((int) $data['initial_rolls'], auth()->user(), 'Lisatud lattu');
            }
            $this->scannedId = $material->id;
        }

        Flux::modal('material-form')->close();
        Flux::toast(variant: 'success', text: $this->editingId ? "{$material->name} salvestatud." : "{$material->name} lisatud, laos {$this->rolls($material->stock_rolls)}.");

        $this->resetForm();
        unset($this->materials, $this->scanned, $this->movements, $this->brands);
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

        unset($this->materials, $this->scanned, $this->movements);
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
            'editingId', 'name', 'brand', 'line', 'type', 'color_name', 'color_hex', 'ean', 'roll_grams', 'roll_price',
            'initial_rolls', 'description', 'slicer_filament', 'is_active',
        ]);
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
                <flux:input wire:model="code" inputmode="numeric" autocomplete="off" placeholder="või sisesta EAN käsitsi" aria-label="EAN-kood" class="grow" />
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
                                {{ $m->ean ?? 'EAN puudub' }} · {{ number_format($m->roll_grams / 1000, $m->roll_grams % 1000 ? 2 : 0, ',', ' ') }} kg rull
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

    {{-- Laoseis --}}
    <div class="mb-3 flex items-baseline justify-between">
        <h2 class="font-heading text-base font-semibold text-black">Laoseis</h2>
        <label class="flex items-center gap-2 text-sm text-pc-muted">
            <input type="checkbox" wire:model.live="showInactive" class="size-4 accent-pc-700"> Näita ka kasutusest väljas
        </label>
    </div>

    <div class="pc-sheet mb-8 divide-y divide-pc-rule/60">
        @forelse ($this->materials->groupBy(fn ($m) => $m->type ?: $m->name) as $type => $group)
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
                                        {{ $material->ean ?? 'EAN puudub' }}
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
            <p class="px-5 py-6 text-sm text-pc-muted">Laos pole veel midagi. Skanni esimese rulli kood.</p>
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
                            <td class="whitespace-nowrap px-4 py-2 text-right {{ $movement->change > 0 ? 'text-black' : 'text-zinc-600' }}">{{ $movement->change > 0 ? '+'.$movement->change : '−'.abs($movement->change) }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-pc-muted">laos {{ $movement->stock_after }}</td>
                            <td class="hidden px-4 py-2 text-pc-muted sm:table-cell">{{ $movement->user?->name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Toote vorm: uus kood, käsitsi lisamine või muutmine --}}
    <flux:modal name="material-form" class="w-full md:w-[34rem]">
        <form wire:submit="save" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ $editingId ? 'Muuda toodet' : ($ean !== '' ? 'Uus toode' : 'Lisa toode') }}</flux:heading>
                @if (! $editingId && $ean !== '')
                    <flux:text class="mt-1">Koodi {{ $ean }} pole veel laos. Täida andmed üks kord, edaspidi tunneb rakendus selle ära.</flux:text>
                @endif
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model.live.debounce.300ms="brand" label="Tootja" placeholder="nt Bambu, eSun" list="material-brands" autocomplete="off" />
                <flux:input wire:model.live.debounce.300ms="type" label="Materjal" placeholder="nt PETG, PETG HF, PLA Matte" list="material-types" autocomplete="off" required />
            </div>

            <div>
                <div class="flex items-end gap-3">
                    <flux:input wire:model.live.debounce.300ms="color_name" label="Värv" placeholder="kirjuta, nt must, tumehall, Jade" autocomplete="off" class="grow" />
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
                <flux:input wire:model="roll_price" label="Rulli hind km-ta, €" type="number" min="0" step="0.01" />
                @unless ($editingId)
                    <flux:input wire:model="initial_rolls" label="Rulle lattu" type="number" min="0" step="1" required />
                @endunless
            </div>

            <flux:input wire:model="ean" label="EAN-kood" inputmode="numeric" placeholder="tühi, kui rullil koodi pole" />

            <flux:input wire:model="description" label="Kasutusala" placeholder="nt välistingimused, autod" />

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
                <flux:button type="submit" variant="primary">Salvesta</flux:button>
            </div>
        </form>

        <datalist id="material-types">
            @foreach (\App\Models\Material::TYPES as $option)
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
