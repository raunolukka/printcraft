@use('App\Support\Format')

@php
    $setting = \App\Models\PricingSetting::current();
    $printers = \App\Models\Printer::active()->orderBy('name')->get();
    $stock = \App\Support\Dashboard\StockStats::make();
    $stockSummary = $stock->summary();
    $stockLow = $stock->low();

    $stats = new \App\Support\Dashboard\DashboardStats;
    $labels = $stats->monthLabels();
    $titles = $stats->monthTitles();
    $quotes = $stats->quotes();
    $printed = $stats->printed();
    $open = $stats->openByStatus();
    $work = $stats->currentWork();

    $offeredSum = array_sum($quotes['offered']);
    $wonSum = array_sum($quotes['won']);
    $winRate = $offeredSum > 0 ? $wonSum / $offeredSum * 100 : null;
    $unanswered = $work->filter->isUnanswered()->count();
    $overdue = $work->filter->isOverdue()->count();

    // Kaks lillat tooni: pakutud hele, võidetud tume (kontrollitud värvipimeduse ja kontrasti suhtes)
    $light = '#9a7fd4';
    $dark = '#58389a';
@endphp

<x-layouts::app title="Ülevaade">
    {{-- Praegune töö --}}
    <section class="mb-10">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-heading text-lg font-semibold text-black">Praegune töö</h2>
            <a href="{{ route('orders.index') }}" wire:navigate class="text-sm text-pc-muted hover:text-black hover:underline">Kõik tellimused</a>
        </div>

        <div class="pc-sheet grid divide-y divide-pc-rule/60 sm:grid-cols-5 sm:divide-x sm:divide-y-0">
            @foreach ($open as $status => $count)
                @php $case = \App\Enums\OrderStatus::from($status); @endphp
                <a href="{{ route('orders.index', ['staatus' => $status]) }}" wire:navigate class="block px-5 py-4 hover:bg-pc-canvas/70">
                    <span class="flex items-center gap-2 text-sm text-zinc-700"><span class="inline-block size-2 rounded-full {{ $case->dotClass() }}"></span>{{ $case->label() }}</span>
                    <span class="mt-1 block font-heading text-2xl font-semibold tabular-nums text-black">{{ $count }}</span>
                    @if ($case === \App\Enums\OrderStatus::Inquiry && $unanswered)
                        <span class="text-xs text-amber-800">{{ $unanswered }} vastamata üle tööpäeva</span>
                    @endif
                </a>
            @endforeach
        </div>

        @if ($work->isNotEmpty())
            <div class="pc-sheet mt-4 overflow-x-auto">
                <table class="w-full text-sm tabular-nums">
                    <thead>
                        <tr class="border-b border-pc-rule text-left text-xs text-pc-muted">
                            <th class="px-4 py-2 font-medium">Tellimus</th>
                            <th class="px-4 py-2 font-medium">Klient</th>
                            <th class="px-4 py-2 font-medium">Staatus</th>
                            <th class="px-4 py-2 font-medium">Tähtaeg</th>
                            <th class="px-4 py-2 font-medium">Prinditud</th>
                            <th class="px-4 py-2 text-right font-medium">Summa</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-pc-rule/60">
                        @foreach ($work as $order)
                            <tr>
                                <td class="px-4 py-2">
                                    <a href="{{ route('orders.show', $order) }}" wire:navigate class="text-black underline decoration-pc-rule underline-offset-4 hover:decoration-black">{{ $order->number }}</a>
                                    <span class="ms-2 text-zinc-700">{{ \Illuminate\Support\Str::limit($order->title, 50) }}</span>
                                </td>
                                <td class="px-4 py-2 text-zinc-700">{{ $order->customer->name }}</td>
                                <td class="px-4 py-2 whitespace-nowrap text-zinc-700">
                                    <span class="me-1.5 inline-block size-2 rounded-full {{ $order->status->dotClass() }}"></span>{{ $order->status->label() }}
                                    @if ($order->isUnanswered())<span class="ms-1 text-amber-800">vastamata</span>@endif
                                </td>
                                <td @class(['px-4 py-2 whitespace-nowrap', 'font-medium text-red-700' => $order->isOverdue(), 'text-zinc-700' => ! $order->isOverdue()])>
                                    {{ $order->due_date?->format('d.m.Y') ?? '–' }}{{ $order->isOverdue() ? ', hilinenud' : '' }}
                                </td>
                                <td class="px-4 py-2 whitespace-nowrap">
                                    @php $progress = $order->progress(); @endphp
                                    @if ($progress['total'] > 0)
                                        <span class="flex items-center gap-2">
                                            <span class="text-xs tabular-nums text-zinc-700">{{ $progress['done'] }}/{{ $progress['total'] }}</span>
                                            <x-progress-bar :done="$progress['done']" :total="$progress['total']" class="w-28" />
                                        </span>
                                    @else
                                        <span class="text-pc-muted">–</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2 text-right text-black">{{ $order->items->isEmpty() ? '–' : Format::eur($order->total()) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="mt-4 text-sm text-pc-muted">Pooleliolevaid töid pole.</p>
        @endif
    </section>

    {{-- Viimased 12 kuud --}}
    <section class="mb-10 grid gap-8 md:grid-cols-2 xl:grid-cols-3">
        <div class="md:col-span-2">
            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-heading text-lg font-semibold text-black">Pakkumised ja võidetud</h2>
                <span class="text-sm text-zinc-700 tabular-nums">
                    {{ Format::eur($wonSum, 0) }} / {{ Format::eur($offeredSum, 0) }}{{ $winRate !== null ? ', '.Format::number($winRate, 0).' %' : '' }}
                </span>
            </div>
            <div class="pc-sheet px-4 pt-4 pb-3">
                <x-bar-chart :labels="$labels" :titles="$titles" unit="€" label="Pakutud ja võidetud summa kuude kaupa"
                    :series="[
                        ['name' => 'Pakutud ('.$quotes['offered_count'].')', 'color' => $light, 'values' => $quotes['offered']],
                        ['name' => 'Võidetud ('.$quotes['won_count'].')', 'color' => $dark, 'values' => $quotes['won']],
                    ]" />
            </div>
        </div>

        <div>
            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-heading text-lg font-semibold text-black">Prinditud detailid</h2>
                <span class="text-sm text-zinc-700 tabular-nums">{{ Format::number(array_sum($printed['parts']), 0) }} tk</span>
            </div>
            <div class="pc-sheet px-4 pt-4 pb-3">
                <x-bar-chart :labels="$labels" :titles="$titles" unit="tk" label="Valmis saanud detailid kuude kaupa"
                    :series="[['name' => 'Detaile', 'color' => $dark, 'values' => $printed['parts']]]" />
            </div>
        </div>

        <div>
            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-heading text-lg font-semibold text-black">Printimise tunnid</h2>
                <span class="text-sm text-zinc-700 tabular-nums">{{ Format::number(array_sum($printed['hours']), 0) }} h</span>
            </div>
            <div class="pc-sheet px-4 pt-4 pb-3">
                <x-bar-chart :labels="$labels" :titles="$titles" unit="h" :decimals="1" label="Valmis tööde printimise tunnid kuude kaupa"
                    :series="[['name' => 'Tunnid', 'color' => $dark, 'values' => $printed['hours']]]" />
            </div>
        </div>

        <div>
            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-heading text-lg font-semibold text-black">Prinditud plaadid</h2>
                <span class="text-sm text-zinc-700 tabular-nums">{{ Format::number(array_sum($printed['plates']), 0) }} tk</span>
            </div>
            <div class="pc-sheet px-4 pt-4 pb-3">
                <x-bar-chart :labels="$labels" :titles="$titles" unit="plaati" label="Valmis tööde plaadid kuude kaupa, koos ebaõnnestunud katsetega"
                    :series="[['name' => 'Plaadid', 'color' => $dark, 'values' => $printed['plates']]]" />
            </div>
        </div>

        <div>
            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-heading text-lg font-semibold text-black">Kulunud materjal</h2>
                <span class="text-sm text-zinc-700 tabular-nums">{{ Format::number(array_sum($printed['kg']), 1) }} kg</span>
            </div>
            <div class="pc-sheet px-4 pt-4 pb-3">
                <x-bar-chart :labels="$labels" :titles="$titles" unit="kg" :decimals="2" label="Valmis töödeks kulunud filament kuude kaupa, koos ebaõnnestunud katsetega"
                    :series="[['name' => 'Filament', 'color' => $dark, 'values' => $printed['kg']]]" />
            </div>
        </div>
    </section>

    {{-- Ladu --}}
    <section class="mb-10">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-heading text-lg font-semibold text-black">Ladu</h2>
            <a href="{{ route('materials.index') }}" wire:navigate class="text-sm text-pc-muted hover:text-black hover:underline">Ava ladu</a>
        </div>

        <dl class="pc-sheet mb-4 grid grid-cols-2 divide-pc-rule/60 lg:grid-cols-4 lg:divide-x">
            <div class="px-4 py-3">
                <dt class="text-xs text-pc-muted">Lao väärtus km-ta</dt>
                <dd class="font-heading text-2xl font-semibold tabular-nums text-black">{{ Format::eur($stockSummary['value'], 0) }}</dd>
            </div>
            <div class="px-4 py-3">
                <dt class="text-xs text-pc-muted">Rulle laos</dt>
                <dd class="font-heading text-2xl font-semibold tabular-nums text-black">{{ $stockSummary['rolls'] }} <span class="text-sm font-normal text-pc-muted">{{ Format::number($stockSummary['kg'], 1) }} kg</span></dd>
            </div>
            <div class="px-4 py-3">
                <dt class="text-xs text-pc-muted">Tooteid laos</dt>
                <dd class="font-heading text-2xl font-semibold tabular-nums text-black">{{ $stockSummary['products'] }} <span class="text-sm font-normal {{ $stockSummary['out'] ? 'text-red-700' : 'text-pc-muted' }}">{{ $stockSummary['out'] }} otsas</span></dd>
            </div>
            <div class="px-4 py-3">
                <dt class="text-xs text-pc-muted">Vajab tähelepanu</dt>
                <dd class="pt-1 text-sm text-zinc-700">
                    @if ($stockSummary['unpriced_rolls'] === 0 && $stockSummary['drafts'] === 0)
                        Kõigil rullidel on hind.
                    @else
                        @if ($stockSummary['unpriced_rolls'])
                            <span class="block text-amber-800">{{ $stockSummary['unpriced_rolls'] }} rulli ilma hinnata (väärtuses 0 €)</span>
                        @endif
                        @if ($stockSummary['drafts'])
                            <a href="{{ route('materials.index') }}" wire:navigate class="block text-amber-800 underline underline-offset-4">{{ $stockSummary['drafts'] }} arvelt loodud toodet kinnitamata ({{ $stockSummary['draft_rolls'] }} rulli)</a>
                        @endif
                    @endif
                </dd>
            </div>
        </dl>

        <div class="grid gap-8 lg:grid-cols-2">
            <div>
                <h3 class="mb-2 font-heading text-base font-semibold text-black">Väärtus materjali kaupa</h3>
                <div class="pc-sheet px-3 py-3 sm:px-4">
                    <x-hbar-chart :bar="$dark" unit="€" label="Lao väärtus materjali kaupa"
                        :rows="array_map(fn ($r) => ['label' => $r['label'], 'value' => $r['value'], 'note' => $r['rolls'].' rulli'], $stock->byType())" />
                </div>
            </div>
            <div>
                <h3 class="mb-2 font-heading text-base font-semibold text-black">Rulle toodete kaupa</h3>
                <div class="pc-sheet px-3 py-3 sm:px-4">
                    <x-hbar-chart :bar="$light" unit="rulli" :limit="12" label="Rullide arv toodete kaupa"
                        :rows="array_map(fn ($r) => ['label' => $r['label'], 'value' => $r['rolls'], 'color' => $r['color'], 'note' => Format::eur($r['value'], 0)], $stock->products())" />
                </div>
            </div>
        </div>

        @if ($stockLow->isNotEmpty())
            <div class="mt-4">
                <h3 class="mb-2 font-heading text-base font-semibold text-black">Otsas või viimane rull</h3>
                <ul class="flex flex-wrap gap-2 text-sm">
                    @foreach ($stockLow as $item)
                        <li class="inline-flex items-center gap-2 rounded-full border border-pc-rule bg-white px-3 py-1">
                            @if ($item->color_hex)
                                <span class="inline-block size-2.5 rounded-full ring-1 ring-black/15" style="background-color: {{ $item->color_hex }}"></span>
                            @endif
                            <span class="text-black">{{ $item->name }}</span>
                            <span class="{{ $item->stock_rolls === 0 ? 'text-red-700' : 'text-pc-muted' }}">{{ $item->stock_rolls === 0 ? 'otsas' : '1 rull' }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>

    <h2 class="mb-4 font-heading text-lg font-semibold text-black">Printerid ja hinnad</h2>
    <div class="grid gap-8 lg:grid-cols-[3fr_minmax(16rem,1.2fr)]">
        <section>
            <div class="mb-3 flex items-baseline justify-between">
                <h3 class="font-heading text-base font-semibold text-black">Printerid</h3>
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
                <h3 class="font-heading text-base font-semibold text-black">Hinnastus</h3>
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
