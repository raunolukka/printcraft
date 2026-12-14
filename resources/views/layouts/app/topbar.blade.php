<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-pc-canvas text-zinc-900 antialiased">
        @php
            $nav = [
                ['dashboard', 'dashboard', 'Ülevaade'],
                ['orders.index', 'orders.*', 'Tellimused'],
                ['calculator.index', 'calculator.*', 'Kalkulaator'],
                ['customers.index', 'customers.*', 'Kliendid'],
                ['printers.index', 'printers.*', 'Printerid'],
                ['materials.index', 'materials.*', 'Materjalid'],
                ['parameters.edit', 'parameters.*', 'Hinnaparameetrid'],
            ];
        @endphp

        <header class="dark bg-pc-black text-white">
            <div class="pc-container flex h-14 items-center gap-8">
                <a href="{{ route('dashboard') }}" wire:navigate class="shrink-0">
                    <x-app-logo class="h-6 w-auto" />
                </a>

                <nav class="-mb-px flex h-full items-stretch gap-6 overflow-x-auto text-sm">
                    @foreach ($nav as [$route, $pattern, $label])
                        <a
                            href="{{ route($route) }}"
                            wire:navigate
                            @class([
                                'flex items-center whitespace-nowrap border-b-2 transition-colors',
                                'border-pc-lavender text-white' => request()->routeIs($pattern),
                                'border-transparent text-white/60 hover:text-white' => ! request()->routeIs($pattern),
                            ])
                        >{{ $label }}</a>
                    @endforeach
                </nav>

                <div class="ms-auto">
                    <flux:dropdown position="bottom" align="end">
                        <button type="button" class="flex items-center gap-2 text-sm text-white/70 hover:text-white">
                            <span class="hidden sm:inline">{{ auth()->user()->name }}</span>
                            <flux:icon.chevron-down variant="micro" />
                        </button>

                        <flux:menu>
                            <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>{{ __('Settings') }}</flux:menu.item>
                            <form method="POST" action="{{ route('logout') }}" class="w-full">
                                @csrf
                                <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer" data-test="logout-button">
                                    {{ __('Log out') }}
                                </flux:menu.item>
                            </form>
                        </flux:menu>
                    </flux:dropdown>
                </div>
            </div>
        </header>

        <main class="pc-container py-8">
            {{ $slot }}
        </main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
