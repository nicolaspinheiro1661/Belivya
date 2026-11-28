<x-layouts::booking :title="__('Privacy and your data')" :seo="['robots' => 'noindex, nofollow']">
    <section class="animate-fade-up rounded-2xl border border-zinc-200 bg-white p-6 text-center shadow-sm sm:p-8 dark:border-zinc-700 dark:bg-zinc-900">
        @if ($expired)
            <flux:heading size="xl" level="1" class="font-display !text-3xl !font-semibold">{{ __('This link has expired') }}</flux:heading>
            <flux:text class="mt-3">{{ __('Please send your request again.') }}</flux:text>
            <a href="{{ route('privacy.request', ['tenant' => $dataRequest->team->slug]) }}" class="mt-6 inline-flex rounded-full bg-brand-700 px-5 py-3 text-sm font-semibold text-white">{{ __('Send a new request') }}</a>
        @else
            <flux:icon.check-circle class="mx-auto size-12 text-lime-600 dark:text-lime-400" />
            <flux:heading size="xl" level="1" class="mt-4 font-display !text-3xl !font-semibold" data-test="data-request-verified">{{ __('Request confirmed') }}</flux:heading>
            <flux:text class="mt-3">{{ __(':clinic received your request and has up to :days days to answer by email.', ['clinic' => $dataRequest->team->name, 'days' => config('belivya.privacy.response_days')]) }}</flux:text>
        @endif
    </section>
</x-layouts::booking>
