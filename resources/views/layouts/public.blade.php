<!DOCTYPE html>
<html lang="et">
    <head>
        @include('partials.head')
        <meta name="description" content="3D-prinditud seinatähed sinu tekstiga. Kinnituvad kahepoolse teibiga, paigaldusšabloon on kaasas.">
        <meta property="og:title" content="{{ $title ?? 'Seinatähed' }} | Printcraft">
        <meta property="og:description" content="3D-prinditud seinatähed sinu tekstiga. Vali kiri, suurus ja värv.">
    </head>
    <body class="min-h-screen bg-pc-canvas text-zinc-900 antialiased">
        <header class="bg-pc-black text-white">
            <div class="pc-container flex h-14 items-center justify-between gap-4">
                <a href="https://printcraft.ee" class="shrink-0"><x-app-logo class="h-6 w-auto" /></a>
                <a href="mailto:info@printcraft.ee" class="text-sm text-pc-grey-light hover:text-white">info@printcraft.ee</a>
            </div>
        </header>

        <main class="pc-container py-8 lg:py-12">
            {{ $slot }}
        </main>

        <footer class="border-t border-pc-rule">
            <div class="pc-container flex flex-wrap justify-between gap-2 py-6 text-sm text-pc-muted">
                <span>Printcraft · 3D-printimine Eestis</span>
                <span><a href="mailto:info@printcraft.ee" class="hover:text-black">info@printcraft.ee</a> · <a href="tel:+37256824045" class="hover:text-black">+372 5682 4045</a></span>
            </div>
        </footer>

        @fluxScripts
    </body>
</html>
