@php
    // Page-level SEO (clinic pages pass $seo); otherwise the Belivya defaults.
    $seo = $seo ?? [];
    $pageTitle = $seo['title'] ?? (filled($title ?? null) ? __($title).' - '.config('app.name', 'Belivya') : config('app.name', 'Belivya').' | '.config('app.slogan'));
    $pageDescription = $seo['description'] ?? config('app.description');
    $pageImage = $seo['image'] ?? url('/apple-touch-icon.png');
    $pageThemeColor = $seo['theme_color'] ?? config('app.theme_color');
@endphp
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />

<title>{{ $pageTitle }}</title>

<meta name="description" content="{{ $pageDescription }}">
@if (! empty($seo['robots']))
    <meta name="robots" content="{{ $seo['robots'] }}">
@endif
@if (! empty($seo['canonical']))
    <link rel="canonical" href="{{ $seo['canonical'] }}">
@endif
<meta name="application-name" content="{{ config('app.name', 'Belivya') }}">
<meta name="theme-color" content="{{ $pageThemeColor }}">
<meta property="og:site_name" content="{{ config('app.name', 'Belivya') }}">
<meta property="og:locale" content="{{ str_replace('-', '_', app()->getLocale()) }}">
<meta property="og:title" content="{{ $pageTitle }}">
<meta property="og:description" content="{{ $pageDescription }}">
<meta property="og:type" content="{{ $seo['type'] ?? 'website' }}">
<meta property="og:image" content="{{ $pageImage }}">
@if (! empty($seo['canonical']))
    <meta property="og:url" content="{{ $seo['canonical'] }}">
@endif
<meta name="twitter:card" content="{{ ! empty($seo['image']) ? 'summary_large_image' : 'summary' }}">
@if (! empty($seo['json_ld']))
    <script type="application/ld+json">{!! json_encode($seo['json_ld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@endif
@if (! empty($seo['preload_image']))
    <link rel="preload" as="image" href="{{ $seo['preload_image'] }}" fetchpriority="high">
@endif

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
