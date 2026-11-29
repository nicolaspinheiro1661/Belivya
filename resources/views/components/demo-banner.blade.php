@props(['team' => null])

{{-- Shown on every screen of the demo environment and on demo clinics, so
     nobody mistakes fictitious data for real data. --}}
@if (config('belivya.demo.enabled') || ($team?->is_demo ?? false))
    <div role="note" class="bg-zinc-900 px-4 py-2 text-center text-xs font-medium text-white dark:bg-champagne dark:text-zinc-900" data-test="demo-banner">
        {{ __('Demonstration environment: all clinics, clients, appointments and figures here are fictitious.') }}
    </div>
@endif
