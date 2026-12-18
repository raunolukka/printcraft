@props([
    'labels' => [],        // kuu lühinimed teljel
    'titles' => [],        // kuu täisnimed vihjes ja tabelis
    'series' => [],        // [['name' => ..., 'color' => '#...', 'values' => [...]]]; mitu seeriat joonistatakse kohakuti (osa tervikust)
    'unit' => '',
    'decimals' => 0,
    'label' => '',         // ligipääsetav kirjeldus
])

@php
    $fmt = fn ($v) => \App\Support\Format::number((float) $v, $decimals).($unit !== '' ? ' '.$unit : '');
    $axisFmt = fn ($v) => \App\Support\Format::number((float) $v, 0);

    $W = 520; $H = 200;
    $left = 44; $right = 4; $top = 10; $bottom = 24;
    $plotW = $W - $left - $right;
    $plotH = $H - $top - $bottom;
    $count = max(1, count($labels));
    $slot = $plotW / $count;

    $max = 0;
    foreach ($series as $s) {
        $max = max($max, ...array_map('floatval', $s['values'] ?: [0]));
    }
    // Ümar samm (1, 2 või 5 korda kümne aste), kuni viis jaotist
    $step = 1;
    if ($max > 0) {
        $raw = $max / 4;
        $pow = 10 ** floor(log10($raw));
        foreach ([1, 2, 5, 10] as $m) {
            if ($m * $pow >= $raw) { $step = $m * $pow; break; }
        }
    }
    $niceMax = max($step, $step * ceil($max / $step));
    $ticks = range(0, $niceMax, $step);
    $y = fn ($v) => $top + $plotH - ($v / $niceMax) * $plotH;
    $base = $top + $plotH;

    // Ülemiste nurkadega ümardatud tulp, põhi vastu telge
    $bar = function (float $x, float $w, float $v) use ($y, $base) {
        $yt = $y($v);
        $h = $base - $yt;
        if ($h <= 0.5) {
            return '';
        }
        $r = min(4, $h, $w / 2);
        return sprintf('M%.1f,%.1f V%.1f Q%.1f,%.1f %.1f,%.1f H%.1f Q%.1f,%.1f %.1f,%.1f V%.1f Z',
            $x, $base, $yt + $r, $x, $yt, $x + $r, $yt, $x + $w - $r, $x + $w, $yt, $x + $w, $yt + $r, $base);
    };

    $tips = [];
    foreach ($labels as $i => $l) {
        $tips[] = [
            'title' => $titles[$i] ?? $l,
            'rows' => array_map(fn ($s) => ['name' => $s['name'], 'color' => $s['color'], 'value' => $fmt($s['values'][$i] ?? 0)], $series),
            'x' => ($left + $slot * ($i + 0.5)) / $W * 100,
        ];
    }
    $widths = count($series) > 1 ? [0.62, 0.36] : [0.5];
@endphp

<figure {{ $attributes->class('relative') }} x-data="{ tip: null, tips: @js($tips) }">
    @if (count($series) > 1)
        <figcaption class="mb-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-700">
            @foreach ($series as $s)
                <span class="inline-flex items-center gap-1.5"><span class="inline-block size-2.5 rounded-sm" style="background: {{ $s['color'] }}"></span>{{ $s['name'] }}</span>
            @endforeach
        </figcaption>
    @endif

    <svg viewBox="0 0 {{ $W }} {{ $H }}" class="block w-full" role="img" aria-label="{{ $label }}">
        @foreach ($ticks as $t)
            <line x1="{{ $left }}" x2="{{ $W - $right }}" y1="{{ $y($t) }}" y2="{{ $y($t) }}" stroke="{{ $t == 0 ? '#9a9a9a' : '#e6e6e6' }}" stroke-width="1" />
            <text x="{{ $left - 6 }}" y="{{ $y($t) + 3.5 }}" text-anchor="end" font-size="11" fill="#6b6b6b">{{ $axisFmt($t) }}</text>
        @endforeach

        @foreach ($labels as $i => $l)
            @php $cx = $left + $slot * ($i + 0.5); @endphp
            @foreach ($series as $k => $s)
                @php $w = $slot * $widths[min($k, count($widths) - 1)]; @endphp
                <path d="{{ $bar($cx - $w / 2, $w, (float) ($s['values'][$i] ?? 0)) }}" fill="{{ $s['color'] }}" stroke="#ffffff" stroke-width="{{ $k > 0 ? 2 : 0 }}" paint-order="stroke" />
            @endforeach
            <text x="{{ $cx }}" y="{{ $H - 7 }}" text-anchor="middle" font-size="11" fill="#6b6b6b">{{ $l }}</text>
            <rect x="{{ $left + $slot * $i }}" y="{{ $top }}" width="{{ $slot }}" height="{{ $plotH }}" fill="transparent"
                x-on:mouseenter="tip = {{ $i }}" x-on:mouseleave="tip = null" />
        @endforeach
        <line x-show="tip !== null" x-cloak :x1="tip !== null ? tips[tip].x * {{ $W / 100 }} : 0" :x2="tip !== null ? tips[tip].x * {{ $W / 100 }} : 0" y1="{{ $top }}" y2="{{ $base }}" stroke="#391f60" stroke-opacity="0.25" stroke-width="1" pointer-events="none" />
    </svg>

    <div x-show="tip !== null" x-cloak
        class="pointer-events-none absolute top-8 z-10 min-w-36 -translate-x-1/2 rounded-lg border border-pc-rule bg-white px-3 py-2 text-xs shadow-sm"
        :style="tip !== null && `left: clamp(4.5rem, ${tips[tip].x}%, calc(100% - 4.5rem))`">
        <template x-if="tip !== null">
            <div>
                <p class="mb-1 font-medium text-black" x-text="tips[tip].title"></p>
                <template x-for="row in tips[tip].rows">
                    <p class="flex items-center justify-between gap-4 tabular-nums text-zinc-700">
                        <span class="inline-flex items-center gap-1.5"><span class="inline-block size-2 rounded-sm" :style="`background: ${row.color}`"></span><span x-text="row.name"></span></span>
                        <span class="text-black" x-text="row.value"></span>
                    </p>
                </template>
            </div>
        </template>
    </div>

    <details class="mt-2 text-xs text-pc-muted">
        <summary class="cursor-pointer select-none hover:text-black">Näita tabelina</summary>
        <table class="mt-2 w-full tabular-nums">
            <thead>
                <tr class="border-b border-pc-rule text-left">
                    <th class="py-1 pe-3 font-medium">Kuu</th>
                    @foreach ($series as $s)
                        <th class="py-1 ps-3 text-right font-medium">{{ $s['name'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-pc-rule/50 text-zinc-700">
                @foreach ($labels as $i => $l)
                    <tr>
                        <td class="py-1 pe-3">{{ $titles[$i] ?? $l }}</td>
                        @foreach ($series as $s)
                            <td class="py-1 ps-3 text-right">{{ $fmt($s['values'][$i] ?? 0) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </details>
</figure>
