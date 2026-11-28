<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-linear-to-b dark:from-zinc-950 dark:to-zinc-900">
        <div class="grid min-h-svh lg:grid-cols-2">
            {{-- Belivya brand panel (desktop): champagne surface, mark, wordmark and slogan. --}}
            <aside class="relative hidden overflow-hidden bg-champagne lg:flex lg:flex-col lg:justify-between lg:p-12 dark:bg-zinc-900" aria-hidden="true">
                <div class="pointer-events-none absolute -bottom-40 -left-40 size-[32rem] rounded-full bg-brand-200/50 blur-3xl dark:bg-brand-950/70"></div>

                <div class="relative flex items-center gap-3 text-zinc-900 dark:text-white">
                    <x-app-logo-icon class="size-9 text-brand-600 dark:text-brand-300" />
                    <span class="brand-wordmark text-3xl">{{ config('app.name', 'Belivya') }}</span>
                </div>

                <div class="relative max-w-md">
                    <span class="mb-6 block h-px w-12 bg-brand-500"></span>
                    <p class="font-display text-5xl font-semibold leading-tight text-zinc-900 dark:text-white">
                        {{ config('app.slogan') }}
                    </p>
                </div>

                <p class="relative text-sm text-zinc-600 dark:text-zinc-400">
                    Gestão para clínicas de estética
                </p>
            </aside>

            <div class="flex flex-col items-center justify-center gap-6 p-6 md:p-10">
                <div class="flex w-full max-w-sm flex-col gap-2">
                    <a href="{{ route('home') }}" class="flex flex-col items-center gap-2 font-medium" wire:navigate>
                        <span class="mb-1 flex size-12 items-center justify-center rounded-xl bg-champagne ring-1 ring-brand-200 dark:bg-brand-950 dark:ring-brand-800">
                            <x-app-logo-icon class="size-7 text-brand-600 dark:text-brand-300" />
                        </span>
                        <span class="brand-wordmark text-2xl text-zinc-900 lg:sr-only dark:text-white">{{ config('app.name', 'Belivya') }}</span>
                    </a>
                    <div class="flex flex-col gap-6 rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm shadow-brand-900/5 sm:p-8 dark:border-zinc-800 dark:bg-zinc-900">
                        {{ $slot }}
                    </div>
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
