@props([
    'sidebar' => false,
])

{{-- Belivya logo: gold lotus on a champagne tile plus the serif wordmark. --}}
@if($sidebar)
    <flux:sidebar.brand :name="config('app.name')" {{ $attributes->class('[&_div:last-child]:brand-wordmark [&_div:last-child]:text-lg') }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-champagne ring-1 ring-brand-200 dark:bg-brand-950 dark:ring-brand-800">
            <x-app-logo-icon class="size-5 text-brand-600 dark:text-brand-300" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="config('app.name')" {{ $attributes->class('[&_div:last-child]:brand-wordmark [&_div:last-child]:text-lg') }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-champagne ring-1 ring-brand-200 dark:bg-brand-950 dark:ring-brand-800">
            <x-app-logo-icon class="size-5 text-brand-600 dark:text-brand-300" />
        </x-slot>
    </flux:brand>
@endif
