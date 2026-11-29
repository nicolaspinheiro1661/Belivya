<?php

use App\Actions\Admin\ClinicAccountManager;
use App\Actions\Billing\SubscriptionManager;
use App\Enums\SubscriptionStatus;
use App\Models\AdminAuditLog;
use App\Models\Customer;
use App\Models\FinancialTransaction;
use App\Models\Scopes\TenantScope;
use App\Models\Staff;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Team;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Platform admin: one clinic's account. Shows the subscription, setup fee,
 * payments and usage counters (no client personal data), and the
 * contractual actions, each recorded in the audit log with its reason.
 */
new #[Layout('layouts::admin')] #[Title('Clinic')] class extends Component
{
    #[Locked]
    public int $teamId;

    public string $reason = '';

    public int $trialDays = 14;

    public function mount(string $team): void
    {
        $this->teamId = Team::query()->findOrFail((int) $team)->id;
    }

    #[Computed]
    public function team(): Team
    {
        return Team::query()->findOrFail($this->teamId);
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
        return SubscriptionPayment::query()->withoutGlobalScope(TenantScope::class)->where('team_id', $this->teamId)->latest('id')->limit(50)->get();
    }

    /**
     * Usage counters only: the platform owner does not need the clinic's
     * client data to manage the account (LGPD minimisation).
     *
     * @return array{customers: int, staff: int, owner: string|null}
     */
    #[Computed]
    public function usage(): array
    {
        return [
            'customers' => Customer::query()->withoutGlobalScope(TenantScope::class)->where('team_id', $this->teamId)->count(),
            'staff' => Staff::query()->withoutGlobalScope(TenantScope::class)->where('team_id', $this->teamId)->where('is_active', true)->count(),
            'owner' => $this->team->owner()?->email,
        ];
    }

    /**
     * @return EloquentCollection<int, AdminAuditLog>
     */
    #[Computed]
    public function history(): EloquentCollection
    {
        return AdminAuditLog::query()->with('user:id,name')->where('team_id', $this->teamId)->latest('id')->limit(30)->get();
    }

    public function suspend(): void
    {
        $this->resetErrorBag();
        app(ClinicAccountManager::class)->suspend($this->team, $this->reason);
        $this->done(__('Clinic suspended.'));
    }

    public function reactivate(): void
    {
        $this->resetErrorBag();
        app(ClinicAccountManager::class)->reactivate($this->team, $this->reason);
        $this->done(__('Clinic reactivated.'));
    }

    public function extendTrial(): void
    {
        $this->resetErrorBag();
        app(ClinicAccountManager::class)->extendTrial($this->team, $this->trialDays, $this->reason);
        $this->done(__('Trial extended.'));
    }

    public function waiveSetupFee(): void
    {
        $this->resetErrorBag();
        app(ClinicAccountManager::class)->waiveSetupFee($this->team, $this->reason);
        $this->done(__('Setup fee waived.'));
    }

    public function money(int $minor): string
    {
        return FinancialTransaction::money($minor, 'BRL');
    }

    private function done(string $message): void
    {
        $this->reason = '';
        unset($this->subscription, $this->history);
        Flux::toast(variant: 'success', text: $message);
    }
}; ?>

<section class="w-full max-w-5xl">
    <flux:button variant="ghost" size="sm" icon="arrow-left" :href="route('admin.clinics')" wire:navigate class="-ms-2 mb-2">{{ __('Clinics') }}</flux:button>
    <flux:heading size="xl" class="font-display !text-4xl !font-semibold" data-test="admin-clinic-name">
        {{ $this->team->name }}
        @if ($this->team->is_demo)
            <flux:badge color="sky" class="ms-2 align-middle">{{ __('Demo') }}</flux:badge>
        @endif
    </flux:heading>
    <flux:subheading>
        <a href="{{ route('booking.show', ['tenant' => $this->team->slug]) }}" target="_blank" class="underline">/{{ $this->team->slug }}</a>
        &middot; {{ __('Owner') }}: {{ $this->usage['owner'] ?? '-' }}
        &middot; {{ __('Created :date', ['date' => $this->team->created_at?->isoFormat('LL')]) }}
    </flux:subheading>

    @php($subscription = $this->subscription)

    <div class="mt-6 grid gap-4 md:grid-cols-3">
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700 md:col-span-2" data-test="admin-clinic-subscription">
            <flux:heading size="lg">{{ __('Subscription') }}</flux:heading>
            <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                <div><dt class="text-zinc-500">{{ __('Plan') }}</dt><dd class="font-medium">{{ $subscription->planConfig()['name'] }} ({{ $this->money($subscription->planConfig()['price_minor']) }}/{{ __('month') }})</dd></div>
                <div><dt class="text-zinc-500">{{ __('Status') }}</dt><dd class="font-medium" data-test="admin-clinic-status">{{ $subscription->status->label() }}</dd></div>
                <div><dt class="text-zinc-500">{{ __('Setup fee') }}</dt><dd class="font-medium">
                    @if ($subscription->setup_fee_paid_at) {{ __('Paid on :date', ['date' => $subscription->setup_fee_paid_at->isoFormat('L')]) }}
                    @elseif ($subscription->setup_fee_waived_at) {{ __('Waived on :date', ['date' => $subscription->setup_fee_waived_at->isoFormat('L')]) }}
                    @else {{ __('Pending') }} @endif
                </dd></div>
                <div><dt class="text-zinc-500">{{ __('Trial until') }}</dt><dd class="font-medium">{{ $subscription->trial_ends_at?->isoFormat('L') ?? '-' }}</dd></div>
                <div><dt class="text-zinc-500">{{ __('Mercado Pago subscription') }}</dt><dd class="font-mono text-xs">{{ $subscription->provider_subscription_id ?? '-' }}</dd></div>
                <div><dt class="text-zinc-500">{{ __('Last payment') }}</dt><dd class="font-medium">{{ $subscription->last_payment_at?->isoFormat('L') ?? '-' }}</dd></div>
                @if ($subscription->suspension_reason)
                    <div class="sm:col-span-2"><dt class="text-zinc-500">{{ __('Suspension reason') }}</dt><dd class="font-medium text-red-700 dark:text-red-400">{{ $subscription->suspension_reason }}</dd></div>
                @endif
            </dl>
        </div>
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:heading size="lg">{{ __('Usage') }}</flux:heading>
            <dl class="mt-3 space-y-2 text-sm">
                <div class="flex justify-between"><dt>{{ __('Clients') }}</dt><dd class="font-medium tabular-nums">{{ $this->usage['customers'] }}</dd></div>
                <div class="flex justify-between"><dt>{{ __('Active professionals') }}</dt><dd class="font-medium tabular-nums">{{ $this->usage['staff'] }}</dd></div>
                <div class="flex justify-between"><dt>{{ __('Onboarding') }}</dt><dd class="font-medium">{{ $this->team->onboarding_completed_at ? __('Completed') : __('Not completed') }}</dd></div>
            </dl>
        </div>
    </div>

    <div class="mt-6 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="admin-clinic-actions">
        <flux:heading size="lg">{{ __('Account actions') }}</flux:heading>
        <flux:text class="mt-1">{{ __('Apply the contract terms. The reason is mandatory and recorded in the audit log.') }}</flux:text>

        <flux:textarea wire:model="reason" :label="__('Reason')" rows="2" class="mt-4" data-test="admin-reason" />
        <flux:error name="reason" />

        <div class="mt-4 flex flex-wrap items-end gap-3">
            @if ($subscription->status === SubscriptionStatus::Suspended)
                <flux:button variant="primary" wire:click="reactivate" data-test="admin-reactivate">{{ __('Reactivate') }}</flux:button>
            @else
                <flux:button variant="danger" wire:click="suspend" wire:confirm="{{ __('Suspend this clinic? The team loses access to the management area and online booking closes. Data is kept.') }}" data-test="admin-suspend">{{ __('Suspend') }}</flux:button>
            @endif

            @if (! $subscription->setup_fee_paid_at && ! $subscription->setup_fee_waived_at)
                <flux:button wire:click="waiveSetupFee" data-test="admin-waive-setup">{{ __('Waive setup fee') }}</flux:button>
            @endif

            @if (in_array($subscription->status, [SubscriptionStatus::Trialing, SubscriptionStatus::Pending, SubscriptionStatus::Expired], true))
                <div class="flex items-end gap-2">
                    <flux:input type="number" min="1" max="90" wire:model="trialDays" :label="__('Days')" class="w-24" />
                    <flux:button wire:click="extendTrial" data-test="admin-extend-trial">{{ __('Extend trial') }}</flux:button>
                </div>
                <flux:error name="days" />
            @endif
        </div>
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:heading size="lg">{{ __('Payments') }}</flux:heading>
            @if ($this->payments->isEmpty())
                <flux:text class="mt-2">{{ __('No payments yet.') }}</flux:text>
            @else
                <ul class="mt-3 divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                    @foreach ($this->payments as $payment)
                        <li class="flex justify-between py-2">
                            <span>{{ ($payment->paid_at ?? $payment->created_at)?->isoFormat('L') }} &middot; {{ $payment->kind === 'setup' ? __('Setup fee') : __('Monthly fee') }} &middot; {{ $payment->status }}</span>
                            <span class="tabular-nums">{{ $this->money($payment->amount_minor) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:heading size="lg">{{ __('Audit log') }}</flux:heading>
            @if ($this->history->isEmpty())
                <flux:text class="mt-2">{{ __('No admin actions yet.') }}</flux:text>
            @else
                <ul class="mt-3 divide-y divide-zinc-100 text-sm dark:divide-zinc-800" data-test="admin-clinic-history">
                    @foreach ($this->history as $log)
                        <li class="py-2">
                            <span class="font-medium">{{ $log->action }}</span> &middot; {{ $log->user->name ?? '-' }} &middot; {{ $log->created_at?->isoFormat('L LT') }}
                            @if ($log->reason)<span class="block text-zinc-600 dark:text-zinc-400">{{ $log->reason }}</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</section>
