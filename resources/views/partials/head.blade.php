<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="icon" href="/favicon.ico" sizes="48x48">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="#000000">
{{-- Avaekraanile lisatuna: nimi Printcraft, avaneb ilma brauseri ribadeta --}}
<meta name="application-name" content="Printcraft">
<meta name="apple-mobile-web-app-title" content="Printcraft">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
<meta name="color-scheme" content="light">
<script>
    // Printcraft on ainult heledas režiimis: eemalda varasem tumeda režiimi valik
    document.documentElement.classList.remove('dark');
    try { localStorage.removeItem('flux.appearance'); } catch (e) {}
</script>
