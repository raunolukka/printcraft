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
                ['wall-letters.index', 'wall-letters.*', 'Seinatähed'],
                ['customers.index', 'customers.*', 'Kliendid'],
                ['printers.index', 'printers.*', 'Printerid'],
                ['materials.index', 'materials.*', 'Ladu'],
                ['parameters.edit', 'parameters.*', 'Hinnaparameetrid'],
            ];
        @endphp

        @php
            $current = collect($nav)->first(fn ($item) => request()->routeIs($item[1]));
        @endphp

        <header class="dark relative z-30 bg-pc-black text-white" x-data="{ menu: false }" x-on:keydown.escape.window="menu = false">
            <div class="pc-container flex h-14 items-center gap-4 lg:gap-8">
                <a href="{{ route('dashboard') }}" wire:navigate class="shrink-0">
                    <x-app-logo class="h-6 w-auto" />
                </a>

                {{-- Laial ekraanil menüü reas --}}
                <nav class="-mb-px hidden h-full items-stretch gap-6 overflow-x-auto text-sm lg:flex">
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

                {{-- Telefonis: praegune leht ja menüünupp --}}
                <button
                    type="button"
                    class="ms-auto flex min-h-11 items-center gap-2 rounded-md px-2 text-sm text-white lg:hidden"
                    x-on:click="menu = ! menu"
                    :aria-expanded="menu"
                    aria-controls="mobile-menu"
                >
                    <span>{{ $current[2] ?? 'Menüü' }}</span>
                    <flux:icon.bars-3 x-show="! menu" class="size-5" />
                    <flux:icon.x-mark x-show="menu" x-cloak class="size-5" />
                </button>

                <div class="hidden lg:ms-auto lg:block">
                    <flux:dropdown position="bottom" align="end">
                        <button type="button" class="flex items-center gap-2 text-sm text-white/70 hover:text-white">
                            <span>{{ auth()->user()->name }}</span>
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

            <nav id="mobile-menu" x-show="menu" x-cloak x-on:click.outside="menu = false" class="absolute inset-x-0 top-14 border-t border-white/10 bg-pc-black pb-3 shadow-lg lg:hidden">
                <div class="pc-container grid">
                    @foreach ($nav as [$route, $pattern, $label])
                        <a
                            href="{{ route($route) }}"
                            wire:navigate
                            x-on:click="menu = false"
                            @class([
                                'flex min-h-12 items-center border-s-2 ps-3 text-base',
                                'border-pc-lavender text-white' => request()->routeIs($pattern),
                                'border-transparent text-white/70' => ! request()->routeIs($pattern),
                            ])
                        >{{ $label }}</a>
                    @endforeach
                    <div class="mt-2 border-t border-white/10 pt-2">
                        <a href="{{ route('profile.edit') }}" wire:navigate class="flex min-h-12 items-center ps-3.5 text-base text-white/70">{{ __('Settings') }}</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="flex min-h-12 w-full items-center ps-3.5 text-left text-base text-white/70">{{ __('Log out') }} ({{ auth()->user()->name }})</button>
                        </form>
                    </div>
                </div>
            </nav>
        </header>

        <main class="pc-container py-5 sm:py-8">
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
