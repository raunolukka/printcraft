@props([
    'sidebar' => false,
])

{{-- Printcrafti logo: valge kiri ja hall kolmnurk, mõeldud tumedale taustale --}}
<img src="{{ asset('images/printcraft-logo.svg') }}" alt="{{ config('app.name', 'Printcraft') }}" {{ $attributes->merge(['class' => 'h-8 w-auto']) }} />
