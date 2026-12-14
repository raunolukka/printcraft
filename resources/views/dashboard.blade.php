@use('App\Support\Format')

@php
    $setting = \App\Models\PricingSetting::current();
    $printers = \App\Models\Printer::active()->orderBy('name')->get();
    $materials = \App\Models\Material::active()->orderBy('name')->get();
@endphp

<x-layouts::app title="Ülevaade">
    <div class="grid gap-8 lg:grid-cols-2 2xl:grid-cols-[3fr_2fr_minmax(16rem,1.2fr)]">
        <section>
            <div class="mb-3 flex items-baseline justify-between">
                <h2 class="font-heading text-lg font-semibold text-black">Printerid</h2>
                <a href="{{ route('printers.index') }}" wire:navigate class="text-sm text-pc-muted hover:text-black hover:underline">Muuda</a>
            </div>
            <div class="pc-sheet overflow-x-auto">
                <table class="w-full text-sm tabular-nums">
                    <thead>
                        <tr class="border-b border-pc-rule text-left text-xs text-pc-muted">
                            <th class="px-4 py-2 font-medium">Printer</th>
                            <th class="px-4 py-2 font-medium">Tööala, mm</th>
                            <th class="px-4 py-2 text-right font-medium">W</th>
                            <th class="px-4 py-2 text-right font-medium">€/h</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-pc-rule/60">
                        @foreach ($printers as $printer)
                            @php($rate = $printer->hourlyRate($setting))
                            <tr>
                                <td class="px-4 py-2 text-black">{{ $printer->name }}</td>
                                <td class="px-4 py-2 text-zinc-600">{{ $printer->buildVolumeLabel() ?? '–' }}</td>
                                <td class="px-4 py-2 text-right text-zinc-600">{{ $printer->power_watts }}</td>
                                <td class="px-4 py-2 text-right {{ $rate === null ? 'text-amber-700' : 'text-black' }}">
                                    {{ $rate === null ? 'ostuhind puudub' : Format::number($rate) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section>
            <div class="mb-3 flex items-baseline justify-between">
                <h2 class="font-heading text-lg font-semibold text-black">Materjalid</h2>
                <a href="{{ route('materials.index') }}" wire:navigate class="text-sm text-pc-muted hover:text-black hover:underline">Muuda</a>
            </div>
            <div class="pc-sheet overflow-x-auto">
                <table class="w-full text-sm tabular-nums">
                    <thead>
                        <tr class="border-b border-pc-rule text-left text-xs text-pc-muted">
                            <th class="px-4 py-2 font-medium">Materjal</th>
                            <th class="px-4 py-2 text-right font-medium">€/kg</th>
                            <th class="px-4 py-2 font-medium">Laos</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-pc-rule/60">
                        @foreach ($materials as $material)
                            <tr>
                                <td class="px-4 py-2 text-black">{{ $material->name }}</td>
                                <td class="px-4 py-2 text-right {{ $material->price_per_kg === null ? 'text-amber-700' : 'text-black' }}">
                                    {{ $material->price_per_kg === null ? 'puudub' : Format::number($material->price_per_kg) }}
                                </td>
                                <td class="px-4 py-2 {{ $material->out_of_stock ? 'text-red-700' : 'text-zinc-600' }}">
                                    {{ $material->out_of_stock ? 'otsas' : 'jah' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="lg:col-span-2 2xl:col-span-1">
            <div class="mb-3 flex items-baseline justify-between">
                <h2 class="font-heading text-lg font-semibold text-black">Hinnastus</h2>
                <a href="{{ route('parameters.edit') }}" wire:navigate class="text-sm text-pc-muted hover:text-black hover:underline">Muuda</a>
            </div>
            <div class="pc-sheet">
                <table class="w-full text-sm tabular-nums">
                    <tbody class="divide-y divide-pc-rule/60">
                        <tr><td class="px-4 py-2 text-zinc-600">Töö</td><td class="px-4 py-2 text-right text-black">{{ Format::eur($setting->labor_rate) }}/h</td></tr>
                        <tr><td class="px-4 py-2 text-zinc-600">Modelleerimine</td><td class="px-4 py-2 text-right {{ $setting->modeling_rate === null ? 'text-amber-700' : 'text-black' }}">{{ $setting->modeling_rate === null ? 'määramata' : Format::eur($setting->modeling_rate).'/h' }}</td></tr>
                        <tr><td class="px-4 py-2 text-zinc-600">Seadistus plaadi kohta</td><td class="px-4 py-2 text-right text-black">{{ Format::number($setting->setup_minutes, 0) }} min</td></tr>
                        <tr><td class="px-4 py-2 text-zinc-600">Raiskamistegur</td><td class="px-4 py-2 text-right text-black">{{ Format::number($setting->waste_factor) }}</td></tr>
                        <tr><td class="px-4 py-2 text-zinc-600">Elekter</td><td class="px-4 py-2 text-right text-black">{{ Format::number($setting->electricity_price, 3) }} €/kWh</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

</x-layouts::app>
