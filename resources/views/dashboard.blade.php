@use('App\Support\Format')

@php
    $setting = \App\Models\PricingSetting::current();
    $printers = \App\Models\Printer::active()->orderBy('name')->get();
    $materials = \App\Models\Material::active()->orderBy('name')->get();

    $printersWithoutPrice = $printers->whereNull('purchase_price')->pluck('name');
    $materialsWithoutPrice = $materials->whereNull('price_per_kg')->pluck('name');
    $materialsOutOfStock = $materials->where('out_of_stock', true)->pluck('name');

    $attention = collect([
        $printersWithoutPrice->isNotEmpty() ? ['Ostuhind puudub', $printersWithoutPrice, route('printers.index')] : null,
        $materialsWithoutPrice->isNotEmpty() ? ['Kilohind puudub', $materialsWithoutPrice, route('materials.index')] : null,
        $materialsOutOfStock->isNotEmpty() ? ['Laost otsas', $materialsOutOfStock, route('materials.index')] : null,
        $setting->modeling_rate === null ? ['Modelleerimise tunnihind on sisestamata', collect(), route('parameters.edit')] : null,
    ])->filter();
@endphp

<x-layouts::app title="Avaleht">
    <div class="grid gap-x-12 gap-y-10 xl:grid-cols-[minmax(0,1fr)_19rem]">
        <section>
            <div class="mb-4 flex items-baseline justify-between gap-4">
                <h1 class="font-heading text-3xl font-bold tracking-tight text-black">Printerid</h1>
                <a href="{{ route('printers.index') }}" wire:navigate class="text-sm text-pc-muted underline decoration-pc-rule underline-offset-4 hover:text-black hover:decoration-black">Muuda printereid</a>
            </div>

            <div class="pc-sheet overflow-x-auto">
                <table class="w-full text-sm tabular-nums">
                    <thead>
                        <tr class="border-b border-pc-rule text-left text-pc-muted">
                            <th class="px-5 py-3 font-medium">Printer</th>
                            <th class="px-5 py-3 font-medium">Tööala, mm</th>
                            <th class="px-5 py-3 text-right font-medium">Võimsus</th>
                            <th class="px-5 py-3 text-right font-medium">Tunnihind</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($printers as $printer)
                            @php($rate = $printer->hourlyRate($setting))
                            <tr class="border-b border-pc-rule/60 last:border-0">
                                <td class="px-5 py-3 font-medium text-black">{{ $printer->name }}</td>
                                <td class="px-5 py-3 text-zinc-700">{{ $printer->buildVolumeLabel() ?? '–' }}</td>
                                <td class="px-5 py-3 text-right text-zinc-700">{{ $printer->power_watts }} W</td>
                                <td class="px-5 py-3 text-right">
                                    @if ($rate === null)
                                        <span class="text-amber-700">ostuhind puudub</span>
                                    @else
                                        <span class="font-medium text-black">{{ Format::eur($rate) }}</span><span class="text-pc-muted">/h</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-5 py-6 text-pc-muted">
                                    Printereid pole veel. <a href="{{ route('printers.index') }}" wire:navigate class="underline">Lisa esimene printer</a>.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <aside class="space-y-10 xl:pt-14">
            <section>
                <h2 class="font-heading text-lg font-semibold text-black">Vajab tähelepanu</h2>

                @if ($attention->isEmpty())
                    <p class="mt-3 text-sm text-pc-muted">Hinnad ja laoseis on korras.</p>
                @else
                    <ul class="mt-3 space-y-4">
                        @foreach ($attention as [$label, $names, $url])
                            <li class="border-l-2 border-amber-500 pl-3">
                                <a href="{{ $url }}" wire:navigate class="text-sm font-medium text-black hover:underline">{{ $label }}</a>
                                @if ($names->isNotEmpty())
                                    <p class="mt-0.5 text-sm text-pc-muted">{{ $names->join(', ') }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section>
                <h2 class="font-heading text-lg font-semibold text-black">Hinnastus</h2>
                <dl class="mt-3 divide-y divide-pc-rule/70 text-sm tabular-nums">
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-pc-muted">Töö</dt>
                        <dd class="text-black">{{ Format::eur($setting->labor_rate) }}/h</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-pc-muted">Modelleerimine</dt>
                        <dd class="text-black">{{ $setting->modeling_rate === null ? '–' : Format::eur($setting->modeling_rate).'/h' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-pc-muted">Seadistus plaadi kohta</dt>
                        <dd class="text-black">{{ Format::number($setting->setup_minutes, 0) }} min</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-pc-muted">Raiskamistegur</dt>
                        <dd class="text-black">{{ Format::number($setting->waste_factor) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-pc-muted">Elekter</dt>
                        <dd class="text-black">{{ Format::number($setting->electricity_price, 3) }} €/kWh</dd>
                    </div>
                </dl>
                <a href="{{ route('parameters.edit') }}" wire:navigate class="mt-3 inline-block text-sm text-pc-muted underline decoration-pc-rule underline-offset-4 hover:text-black hover:decoration-black">Muuda hinnaparameetreid</a>
            </section>
        </aside>
    </div>
</x-layouts::app>
