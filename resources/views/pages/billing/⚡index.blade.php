<?php

use App\Actions\Billing\SubscriptionManager;
use App\Enums\SubscriptionStatus;
use App\Models\FinancialTransaction;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Team;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Subscription page of a clinic (owners and admins): current plan and
 * status, the three plans, Mercado Pago checkout, plan change, cancellation
 * and the charge history. Shows only state stored on the server, which
 * changes from verified Mercado Pago data, never from this page.
 */
new #[Title('Subscription')] class extends Component
{
    #[Locked]
    public Team $team;

    public function mount(Team $current_team): void
    {
        $this->team = $current_team->refresh();

        Gate::authorize('update', $this->team);
    }

    public function choosePlan(string $plan): void
    {
        Gate::authorize('update', $this->team);

        $result = app(SubscriptionManager::class)->checkout($this->team, $plan, (string) Auth::user()->email);

        unset($this->subscription);

        if ($result['redirect'] !== null) {
            $this->redirect($result['redirect']);

            return;
        }

        Flux::toast(variant: 'success', text: __('Plan changed. The next charge uses the new price.'));
    }

    public function cancelSubscription(): void
    {
        Gate::authorize('update', $this->team);

        app(SubscriptionManager::class)->cancel($this->team);

        unset($this->subscription);

        Flux::modal('cancel-subscription')->close();
        Flux::toast(variant: 'success', text: __('Subscription canceled. You keep access until the end of the paid period.'));
    }

    #[Computed]
    public function subscription(): Subscription
    {
        return app(SubscriptionManager::class)->for($this->team);
    }

    /**
     * @return EloquentCollection<int, SubscriptionPayment>
     */
    #[Computed]
    public function payments(): EloquentCollection
    {
        return SubscriptionPayment::query()->latest('id')->limit(24)->get();
    }

    public function money(int $minor): string
    {
        return FinancialTransaction::money($minor, 'BRL');
    }

    public function featureLabel(string $feature): string
    {
        return match ($feature) {
            'online_booking' => __('Public page and online booking'),
            'clients' => __('Clients, history and LGPD tools'),
            'finance' => __('Finance and reports'),
            'email_reminders' => __('Email confirmations and reminders'),
            'whatsapp' => __('Automatic WhatsApp messages (official API)'),
            'gallery' => __('Photo gallery on the public page'),
            'priority_support' => __('Priority support'),
            'onboarding' => __('Guided setup of your clinic'),
            default => $feature,
        };
    }
}; ?>

<section class="w-full max-w-5xl">
    <flux:heading size="xl">{{ __('Subscription') }}</flux:heading>
    <flux:subheading>{{ __('Your plan, payments and billing, processed securely by Mercado Pago.') }}</flux:subheading>

    @if (session('billing_notice'))
        <flux:callout icon="information-circle" class="mt-6" data-test="billing-notice">
            <flux:callout.text>{{ session('billing_notice') }}</flux:callout.text>
        </flux:callout>
    @endif

    @php($subscription = $this->subscription)

    <div class="mt-6 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700" data-test="billing-status">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <flux:text>{{ __('Current plan') }}</flux:text>
                <p class="mt-1 font-display text-3xl font-semibold text-zinc-900 dark:text-white">{{ $subscription->planConfig()['name'] }}</p>
            </div>
            <flux:badge :color="match ($subscription->status) { SubscriptionStatus::Active => 'lime', SubscriptionStatus::Trialing, SubscriptionStatus::Pending => 'sky', SubscriptionStatus::PastDue => 'amber', default => 'red' }" data-test="billing-status-badge">{{ $subscription->status->label() }}</flux:badge>
        </div>

        <div class="mt-4 space-y-1 text-sm text-zinc-700 dark:text-zinc-300">
            @if (in_array($subscription->status, [SubscriptionStatus::Trialing, SubscriptionStatus::Pending], true) && $subscription->trial_ends_at)
                <p>{{ __('Free trial until :date.', ['date' => $subscription->trial_ends_at->setTimezone($team->timezone)->isoFormat('LL')]) }}</p>
            @endif
            @if ($subscription->status === SubscriptionStatus::Pending)
                <p>{{ __('We are waiting for Mercado Pago to confirm the payment. Access is released only after this confirmation.') }}</p>
            @endif
            @if ($subscription->status === SubscriptionStatus::Active && $subscription->current_period_end)
                <p>{{ __('Next charge around :date.', ['date' => $subscription->current_period_end->setTimezone($team->timezone)->isoFormat('LL')]) }}</p>
            @endif
            @if ($subscription->status === SubscriptionStatus::PastDue && $subscription->grace_ends_at)
                <p class="font-medium text-amber-800 dark:text-amber-300">{{ __('The last payment was not approved. Update your payment method in Mercado Pago before :date to avoid suspension.', ['date' => $subscription->grace_ends_at->setTimezone($team->timezone)->isoFormat('LL')]) }}</p>
            @endif
            @if ($subscription->status === SubscriptionStatus::Canceled && $subscription->ends_at)
                <p>{{ __('Canceled. Access until :date.', ['date' => $subscription->ends_at->setTimezone($team->timezone)->isoFormat('LL')]) }}</p>
            @endif
            @if (in_array($subscription->status, [SubscriptionStatus::Suspended, SubscriptionStatus::Expired], true))
                <p class="font-medium text-red-700 dark:text-red-400">{{ __('Access to the management area and online booking is paused. Choose a plan to reactivate. Your data is kept.') }}</p>
            @endif
        </div>

        @if ($subscription->status === SubscriptionStatus::Active && $subscription->provider_subscription_id)
            <flux:modal.trigger name="cancel-subscription">
                <flux:button variant="ghost" size="sm" class="mt-4" data-test="billing-cancel-button">{{ __('Cancel subscription') }}</flux:button>
            </flux:modal.trigger>
        @endif
        <flux:error name="cancel" />
    </div>

    <div @class(['mt-8 grid gap-5', 'lg:grid-cols-3' => count(Subscription::plansForSale()) >= 3, 'lg:grid-cols-2' => count(Subscription::plansForSale()) === 2, 'max-w-md' => count(Subscription::plansForSale()) === 1]) data-test="billing-plans">
        @foreach (Subscription::plansForSale() as $key => $plan)
            @php($isCurrent = $subscription->plan === $key && $subscription->status === SubscriptionStatus::Active)
            <div wire:key="plan-{{ $key }}" @class(['flex flex-col rounded-2xl border p-6', 'border-brand-600 ring-1 ring-brand-600' => $loop->first, 'border-zinc-200 dark:border-zinc-700' => ! $loop->first])>
                <p class="font-display text-2xl font-semibold text-zinc-900 dark:text-white">{{ $plan['name'] }}</p>
                <p class="mt-2"><span class="text-3xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $this->money($plan['price_minor']) }}</span><span class="text-sm text-zinc-500">/{{ __('month') }}</span></p>
                @if ($plan['setup_fee_minor'] > 0)
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400" data-test="billing-setup-fee">
                        @if ($subscription->setup_fee_paid_at || $subscription->setup_fee_waived_at)
                            {{ __('Setup fee: settled') }}
                        @else
                            {{ __('+ one-time setup fee of :amount', ['amount' => $this->money($plan['setup_fee_minor'])]) }}
                        @endif
                    </p>
                @endif
                <ul class="mt-5 flex-1 space-y-2 text-sm text-zinc-700 dark:text-zinc-300">
                    <li class="flex gap-2"><flux:icon.check class="size-4 shrink-0 text-brand-700 dark:text-brand-300" />{{ $plan['staff_limit'] === null ? __('Unlimited professionals') : trans_choice('Up to :count professional|Up to :count professionals', $plan['staff_limit'], ['count' => $plan['staff_limit']]) }}</li>
                    @foreach ($plan['features'] as $feature)
                        <li class="flex gap-2"><flux:icon.check class="size-4 shrink-0 text-brand-700 dark:text-brand-300" />{{ $this->featureLabel($feature) }}</li>
                    @endforeach
                </ul>
                @if ($isCurrent)
                    <flux:button class="mt-6 w-full" disabled>{{ __('Your current plan') }}</flux:button>
                @else
                    <flux:button variant="primary" class="mt-6 w-full" wire:click="choosePlan('{{ $key }}')" data-test="billing-choose-{{ $key }}">
                        @if ($subscription->status === SubscriptionStatus::Active)
                            {{ __('Switch to :plan', ['plan' => $plan['name']]) }}
                        @elseif ($subscription->setupFeeDue($key))
                            {{ __('Pay setup fee (step 1 of 2)') }}
                        @else
                            {{ __('Activate monthly subscription') }}
                        @endif
                    </flux:button>
                @endif
            </div>
        @endforeach
    </div>
    <flux:error name="plan" class="mt-3" />
    <flux:text size="sm" class="mt-3">{{ __('You will be taken to Mercado Pago to pay. Monthly charge, cancel anytime.') }}</flux:text>

    <div class="mt-10">
        <flux:heading size="lg">{{ __('Payment history') }}</flux:heading>
        @if ($this->payments->isEmpty())
            <flux:text class="mt-2">{{ __('No charges yet.') }}</flux:text>
        @else
            <div class="mt-3 overflow-x-auto rounded-lg" tabindex="0" role="region" aria-label="{{ __('Payment history') }}">
                <table class="min-w-full text-sm" data-test="billing-payments">
                    <thead><tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700"><th class="py-2 pe-4 font-medium">{{ __('Date') }}</th><th class="py-2 pe-4 font-medium">{{ __('Status') }}</th><th class="py-2 text-right font-medium">{{ __('Amount') }}</th></tr></thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($this->payments as $payment)
                            <tr wire:key="payment-{{ $payment->id }}">
                                <td class="py-2 pe-4">{{ ($payment->paid_at ?? $payment->created_at)?->setTimezone($team->timezone)->isoFormat('L') }}</td>
                                <td class="py-2 pe-4">{{ $payment->kind === 'setup' ? __('Setup fee') : __('Monthly fee') }} &middot; {{ match ($payment->status) { 'approved' => __('Approved'), 'rejected' => __('Rejected'), 'refunded' => __('Refunded'), default => __('Pending') } }}</td>
                                <td class="py-2 text-right tabular-nums">{{ $this->money($payment->amount_minor) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <flux:modal name="cancel-subscription" focusable class="max-w-lg">
        <form wire:submit="cancelSubscription" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Cancel subscription?') }}</flux:heading>
                <flux:subheading>{{ __('No new charges will be made. You keep access until the end of the period already paid.') }}</flux:subheading>
            </div>
            <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Keep subscription') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" type="submit" data-test="billing-cancel-confirm">{{ __('Cancel subscription') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
