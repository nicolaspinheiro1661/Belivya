@php
    $plans = \App\Models\Subscription::plans();
    $money = fn (int $minor): string => \App\Models\FinancialTransaction::money($minor, 'BRL');
    $features = [
        'online_booking' => __('Public page and online booking'),
        'clients' => __('Clients, history and LGPD tools'),
        'finance' => __('Finance and reports'),
        'email_reminders' => __('Email confirmations and reminders'),
        'whatsapp' => __('Automatic WhatsApp messages (official API)'),
        'gallery' => __('Photo gallery on the public page'),
        'priority_support' => __('Priority support'),
    ];
@endphp
<x-layouts.public title="Pricing">
    <section class="mx-auto w-full max-w-6xl px-4 py-16 sm:px-6">
        <div class="mx-auto max-w-2xl text-center">
            <h1 class="font-display text-5xl font-semibold text-zinc-900 dark:text-white">{{ __('Pricing') }}</h1>
            <p class="mt-4 text-lg text-zinc-600 dark:text-zinc-300">
                {{ __('Try free for :days days. Then choose the plan that fits your clinic. Monthly, cancel anytime.', ['days' => config('belivya.billing.trial_days')]) }}
            </p>
        </div>

        <div class="mt-12 grid gap-6 lg:grid-cols-3">
            @foreach ($plans as $key => $plan)
                <div @class(['flex flex-col rounded-2xl border bg-white p-8 dark:bg-zinc-900', 'border-brand-600 shadow-xl shadow-brand-900/10 ring-1 ring-brand-600' => $key === 'profissional', 'border-zinc-200 dark:border-zinc-800' => $key !== 'profissional'])>
                    @if ($key === 'profissional')
                        <span class="mb-4 self-start rounded-full bg-champagne px-3 py-1 text-xs font-semibold text-brand-800 dark:bg-brand-950 dark:text-brand-200">{{ __('Most chosen') }}</span>
                    @endif
                    <h2 class="font-display text-3xl font-semibold text-zinc-900 dark:text-white">{{ $plan['name'] }}</h2>
                    <p class="mt-3"><span class="text-4xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $money($plan['price_minor']) }}</span><span class="text-sm text-zinc-500 dark:text-zinc-400">/{{ __('month') }}</span></p>
                    <ul class="mt-6 flex-1 space-y-3 text-sm text-zinc-700 dark:text-zinc-300">
                        <li class="flex items-start gap-2"><flux:icon.check class="mt-0.5 size-4 shrink-0 text-brand-700 dark:text-brand-300" />{{ $plan['staff_limit'] === null ? __('Unlimited professionals') : trans_choice('Up to :count professional|Up to :count professionals', $plan['staff_limit'], ['count' => $plan['staff_limit']]) }}</li>
                        @foreach ($plan['features'] as $feature)
                            <li class="flex items-start gap-2"><flux:icon.check class="mt-0.5 size-4 shrink-0 text-brand-700 dark:text-brand-300" />{{ $features[$feature] ?? $feature }}</li>
                        @endforeach
                    </ul>
                    <a href="{{ route('register') }}" @class(['mt-8 block rounded-full px-5 py-3 text-center text-sm font-semibold focus:outline-2 focus:outline-offset-2 focus:outline-brand-600', 'bg-brand-700 text-white hover:bg-brand-800' => $key === 'profissional', 'text-zinc-900 ring-1 ring-zinc-300 hover:ring-brand-400 dark:text-white dark:ring-zinc-700' => $key !== 'profissional'])>
                        {{ __('Start free trial') }}
                    </a>
                </div>
            @endforeach
        </div>
    </section>

    <section aria-labelledby="faq-heading" class="border-t border-zinc-200 dark:border-zinc-800">
        <div class="mx-auto w-full max-w-3xl px-4 py-16 sm:px-6">
            <h2 id="faq-heading" class="font-display text-3xl font-semibold text-zinc-900 dark:text-white">{{ __('Frequently asked questions') }}</h2>
            <dl class="mt-8 space-y-8">
                <div>
                    <dt class="font-medium text-zinc-900 dark:text-white">{{ __('How does the free trial work?') }}</dt>
                    <dd class="mt-2 max-w-prose text-sm text-zinc-600 dark:text-zinc-400">{{ __('Create your account and use everything for :days days, no card required. At the end, choose a plan to continue.', ['days' => config('belivya.billing.trial_days')]) }}</dd>
                </div>
                <div>
                    <dt class="font-medium text-zinc-900 dark:text-white">{{ __('How do I pay?') }}</dt>
                    <dd class="mt-2 max-w-prose text-sm text-zinc-600 dark:text-zinc-400">{{ __('By credit card through Mercado Pago, charged monthly. Your plan is activated as soon as Mercado Pago confirms the payment.') }}</dd>
                </div>
                <div>
                    <dt class="font-medium text-zinc-900 dark:text-white">{{ __('Can I cancel?') }}</dt>
                    <dd class="mt-2 max-w-prose text-sm text-zinc-600 dark:text-zinc-400">{{ __('Yes, anytime and without a fee. You keep access until the end of the period already paid.') }}</dd>
                </div>
                <div>
                    <dt class="font-medium text-zinc-900 dark:text-white">{{ __('What happens if a payment fails?') }}</dt>
                    <dd class="mt-2 max-w-prose text-sm text-zinc-600 dark:text-zinc-400">{{ __('You have :days days to update the payment. After that, access is paused until the payment is made. Your data is kept.', ['days' => config('belivya.billing.grace_days')]) }}</dd>
                </div>
            </dl>
        </div>
    </section>
</x-layouts.public>
