<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? __($title).' - '.config('app.name', 'Belivya') : config('app.name', 'Belivya').' | '.config('app.slogan') }}
</title>

<meta name="application-name" content="{{ config('app.name', 'Belivya') }}">
<meta name="theme-color" content="{{ config('app.theme_color') }}">
<meta property="og:site_name" content="{{ config('app.name', 'Belivya') }}">
<meta property="og:title" content="{{ filled($title ?? null) ? __($title).' - '.config('app.name', 'Belivya') : config('app.name', 'Belivya').' | '.config('app.slogan') }}">
<meta property="og:description" content="{{ config('app.description') }}">
<meta property="og:type" content="website">
<meta property="og:image" content="{{ url('/apple-touch-icon.png') }}">

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
