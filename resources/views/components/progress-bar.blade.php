@props([
    'done' => 0,
    'total' => 0,
    'label' => true,   // näita „4 / 20“ ja protsenti
])

{{-- Tootmise järg: prinditud / tellitud --}}
@php
    $percent = $total > 0 ? (int) floor(min($done, $total) / $total * 100) : 0;
    $complete = $total > 0 && $done >= $total;
@endphp

<span {{ $attributes->class('inline-flex min-w-0 items-center gap-2') }} title="Prinditud {{ $done }} / {{ $total }} tk ({{ $percent }} %)">
    <span class="relative h-1.5 w-full min-w-12 overflow-hidden rounded-full bg-pc-rule/70" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $done }}" aria-label="Prinditud">
        <span class="absolute inset-y-0 left-0 rounded-full {{ $complete ? 'bg-emerald-600' : 'bg-pc-700' }}" style="width: {{ $percent }}%"></span>
    </span>
    @if ($label)
        <span class="shrink-0 text-xs tabular-nums {{ $complete ? 'text-emerald-700' : 'text-zinc-700' }}">{{ $percent }} %</span>
    @endif
</span>
