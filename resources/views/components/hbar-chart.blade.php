@props([
    'rows' => [],          // [['label' => ..., 'value' => ..., 'color' => '#hex' (filamendi toon, valikuline), 'note' => ...]]
    'unit' => '',
    'decimals' => 0,
    'label' => '',         // ligipääsetav kirjeldus
    'bar' => '#58389a',
    'limit' => null,       // mitu rida näidata; ülejäänud „Näita kõiki“ all
])

{{-- Rõhtne tulpdiagramm pikkade nimedega kategooriatele: nimi, tulp (põhi vasakul), väärtus tulba järel --}}
@php
    $fmt = fn ($v) => \App\Support\Format::number((float) $v, $decimals).($unit !== '' ? ' '.$unit : '');
    $max = max(1e-9, ...array_map(fn ($r) => (float) $r['value'], $rows ?: [['value' => 0]]));
    $hidden = $limit !== null ? max(0, count($rows) - $limit) : 0;
@endphp

<figure {{ $attributes->class('m-0') }} x-data="{ all: false }" aria-label="{{ $label }}">
    @if ($rows === [])
        <p class="py-6 text-center text-sm text-pc-muted">Andmeid pole.</p>
    @else
        <ul class="space-y-1" role="list">
            @foreach ($rows as $i => $row)
                <li
                    @if ($limit !== null && $i >= $limit) x-show="all" x-cloak @endif
                    class="group grid grid-cols-[minmax(0,11rem)_minmax(0,1fr)] items-center gap-3 rounded-md px-1 py-1 hover:bg-pc-canvas sm:grid-cols-[minmax(0,14rem)_minmax(0,1fr)]"
                    title="{{ $row['label'] }}: {{ $fmt($row['value']) }}{{ isset($row['note']) ? ', '.$row['note'] : '' }}"
                >
                    <span class="flex min-w-0 items-center gap-2 text-sm text-zinc-800">
                        @if (array_key_exists('color', $row))
                            @if ($row['color'])
                                <span class="inline-block size-3 shrink-0 rounded-full ring-1 ring-black/15" style="background-color: {{ $row['color'] }}"></span>
                            @else
                                <span class="inline-block size-3 shrink-0 rounded-full border border-dashed border-pc-rule"></span>
                            @endif
                        @endif
                        <span class="truncate">{{ $row['label'] }}</span>
                    </span>
                    <span class="flex min-w-0 items-center gap-3">
                        <span class="relative h-2.5 grow">
                            <span class="absolute inset-y-0 left-0 rounded-e-[4px]" style="width: {{ max(0.5, (float) $row['value'] / $max * 100) }}%; background: {{ $bar }}"></span>
                        </span>
                        <span class="w-20 shrink-0 text-right text-xs tabular-nums text-zinc-700">{{ $fmt($row['value']) }}</span>
                    </span>
                </li>
            @endforeach
        </ul>

        @if ($hidden > 0)
            <button type="button" class="mt-2 text-xs text-pc-muted underline underline-offset-4 hover:text-black" x-on:click="all = ! all"
                x-text="all ? 'Näita vähem' : 'Näita kõiki ({{ count($rows) }})'"></button>
        @endif
    @endif
</figure>
