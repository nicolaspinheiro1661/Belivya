@props([
    'title' => null,
])

{{-- Belivya platform admin panel layout: separate from the clinic area. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head', ['title' => $title, 'seo' => ['robots' => 'noindex, nofollow']])
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2" wire:navigate>
                    <x-app-logo-icon class="size-7 text-brand-600 dark:text-brand-300" />
                    <span class="brand-wordmark text-lg text-zinc-900 dark:text-white">{{ config('app.name') }}</span>
                </a>
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:badge color="zinc" size="sm" class="mx-2 self-start !text-zinc-800 dark:!text-zinc-100">{{ __('Platform admin') }}</flux:badge>

            <flux:sidebar.nav>
                <flux:sidebar.item icon="chart-bar" :href="route('admin.dashboard')" :current="request()->routeIs('admin.dashboard')" wire:navigate>{{ __('Overview') }}</flux:sidebar.item>
                <flux:sidebar.item icon="building-storefront" :href="route('admin.clinics')" :current="request()->routeIs('admin.clinics*')" wire:navigate>{{ __('Clinics') }}</flux:sidebar.item>
                <flux:sidebar.item icon="banknotes" :href="route('admin.payments')" :current="request()->routeIs('admin.payments')" wire:navigate>{{ __('Payments') }}</flux:sidebar.item>
                <flux:sidebar.item icon="squares-2x2" :href="route('admin.plans')" :current="request()->routeIs('admin.plans')" wire:navigate>{{ __('Plans') }}</flux:sidebar.item>
                <flux:sidebar.item icon="inbox-arrow-down" :href="route('admin.leads')" :current="request()->routeIs('admin.leads')" wire:navigate>{{ __('Demo requests') }}</flux:sidebar.item>
            </flux:sidebar.nav>

            <flux:spacer />

            <flux:sidebar.nav>
                <flux:sidebar.item icon="arrow-left" :href="route('home')">{{ __('Back to the site') }}</flux:sidebar.item>
            </flux:sidebar.nav>
        </flux:sidebar>

        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />
        </flux:header>

        <flux:main>
            {{ $slot }}
        </flux:main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
