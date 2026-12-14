@php
    $setting = \App\Models\PricingSetting::current();
    $printers = \App\Models\Printer::active()->orderBy('name')->get();
    $materials = \App\Models\Material::active()->orderBy('name')->get();
    $printersWithoutPrice = $printers->whereNull('purchase_price');
    $materialsWithoutPrice = $materials->whereNull('price_per_kg');
@endphp

<x-layouts::app title="Avaleht">
    <div class="flex w-full flex-col gap-6">
        <div>
            <flux:heading size="xl" level="1">Tere, {{ auth()->user()->name }}</flux:heading>
            <flux:subheading>Printcrafti tööriist: hinnad, pakkumised, tellimused ja filamendi ladu.</flux:subheading>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <a href="{{ route('printers.index') }}" wire:navigate class="block">
                <flux:card class="h-full transition hover:border-accent">
                    <flux:text>Printerid kasutusel</flux:text>
                    <flux:heading size="xl" class="mt-1">{{ $printers->count() }}</flux:heading>
                    @if ($printersWithoutPrice->isNotEmpty())
                        <flux:badge size="sm" color="amber" class="mt-3">{{ $printersWithoutPrice->count() }} ostuhind puudub</flux:badge>
                    @else
                        <flux:badge size="sm" color="green" class="mt-3">Tunnihinnad olemas</flux:badge>
                    @endif
                </flux:card>
            </a>

            <a href="{{ route('materials.index') }}" wire:navigate class="block">
                <flux:card class="h-full transition hover:border-accent">
                    <flux:text>Materjalid kasutusel</flux:text>
                    <flux:heading size="xl" class="mt-1">{{ $materials->count() }}</flux:heading>
                    @if ($materialsWithoutPrice->isNotEmpty())
                        <flux:badge size="sm" color="amber" class="mt-3">{{ $materialsWithoutPrice->count() }} hind puudub</flux:badge>
                    @else
                        <flux:badge size="sm" color="green" class="mt-3">Hinnad olemas</flux:badge>
                    @endif
                </flux:card>
            </a>

            <a href="{{ route('parameters.edit') }}" wire:navigate class="block">
                <flux:card class="h-full transition hover:border-accent">
                    <flux:text>Töö tunnihind</flux:text>
                    <flux:heading size="xl" class="mt-1">{{ \App\Support\Format::eur($setting->labor_rate) }}/h</flux:heading>
                    <flux:text class="mt-3">Raiskamistegur {{ \App\Support\Format::number($setting->waste_factor) }}, seadistus {{ \App\Support\Format::number($setting->setup_minutes, 0) }} min plaadi kohta</flux:text>
                </flux:card>
            </a>
        </div>

        <flux:card>
            <flux:heading size="lg">Tulekul</flux:heading>
            <flux:text class="mt-2">Kalkulaator koos 3MF-faili lugemisega, seejärel tellimused ja PDF-pakkumine.</flux:text>
        </flux:card>
    </div>
</x-layouts::app>
