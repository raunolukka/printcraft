<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<meta name="theme-color" content="#000000">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
<meta name="color-scheme" content="light">
<script>
    // Printcraft on ainult heledas režiimis: eemalda varasem tumeda režiimi valik
    document.documentElement.classList.remove('dark');
    try { localStorage.removeItem('flux.appearance'); } catch (e) {}
</script>
