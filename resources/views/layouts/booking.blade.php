@props([
    'title' => null,
    'wide' => false,
    'seo' => null,
])

{{-- Public layout for clinic pages: the wide clinic page (phase 3) and the
     calm centered column used by the confirmation and manage pages, with a
     "powered by" footer. The clinic's brand accent applies throughout. --}}
@php($bookingTeam = app(\App\Data\CurrentTenant::class)->get())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
    <head>
        @include('partials.head', ['title' => $title, 'seo' => $seo])
    </head>
    <body class="min-h-screen bg-zinc-50 text-zinc-800 antialiased dark:bg-zinc-950 dark:text-zinc-200" @if ($bookingTeam?->brand_color) style="{{ $bookingTeam->brand_color->cssVariables() }}" @endif>
        <x-demo-banner :team="$bookingTeam" />
        <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-brand-600 focus:px-4 focus:py-2 focus:text-white">
            {{ __('Skip to content') }}
        </a>

        <main id="main" @class([
            'w-full',
            'mx-auto max-w-2xl px-4 py-8 sm:px-6 sm:py-12' => ! $wide,
        ])>
            {{ $slot }}
        </main>

        <footer @class(['w-full px-4 pb-28 pt-8 sm:px-6 md:pb-10', 'mx-auto max-w-2xl' => ! $wide])>
            <p class="flex items-center justify-center gap-1.5 text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('Powered by') }}
                <a href="{{ route('home') }}" class="inline-flex items-center gap-1 rounded-md text-zinc-700 hover:text-brand-800 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:text-zinc-300 dark:hover:text-brand-200">
                    <x-app-logo-icon class="size-4 text-brand-600 dark:text-brand-300" aria-hidden="true" />
                    <span class="brand-wordmark text-base">{{ config('app.name') }}</span>
                </a>
            </p>
        </footer>

        @fluxScripts
    </body>
</html>
