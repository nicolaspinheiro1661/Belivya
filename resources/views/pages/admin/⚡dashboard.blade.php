<?php

use App\Actions\Admin\PlatformMetrics;
use App\Enums\SubscriptionStatus;
use App\Models\AdminAuditLog;
use App\Models\FinancialTransaction;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Platform admin overview (phase 5): real indicators only (demo clinics
 * excluded, revenue from approved Mercado Pago payments) and the latest
 * admin actions.
 */
new #[Layout('layouts::admin')] #[Title('Belivya admin')] class extends Component
{
    /**
     * @return array{clinics: int, new_clinics_30d: int, by_status: array<string, int>, mrr_minor: int, revenue_30d_minor: int, setup_fees_minor: int, canceled_30d: int, open_leads: int}
     */
    #[Computed]
    public function metrics(): array
    {
        return app(PlatformMetrics::class)->compute();
    }

    /**
     * @return EloquentCollection<int, AdminAuditLog>
     */
    #[Computed]
    public function recentActions(): EloquentCollection
    {
        return AdminAuditLog::query()->with(['user:id,name', 'team:id,name'])->latest('id')->limit(10)->get();
    }

    public function money(int $minor): string
    {
        return FinancialTransaction::money($minor, 'BRL');
    }
}; ?>

<section class="w-full">
    <flux:heading size="xl" class="font-display !text-4xl !font-semibold">{{ __('Overview') }}</flux:heading>
    <flux:subheading>{{ __('Real figures only. Demo clinics are not counted.') }}</flux:subheading>

    @php($m = $this->metrics)

    <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-test="admin-metrics">
        <div class="rounded-xl border border-zinc-200 bg-champagne/50 p-5 dark:border-zinc-700 dark:bg-zinc-800">
            <flux:text>{{ __('MRR (active plans)') }}</flux:text>
            <p class="mt-1 text-2xl font-semibold tabular-nums" data-test="admin-mrr">{{ $this->money($m['mrr_minor']) }}</p>
        </div>
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:text>{{ __('Received in the last 30 days') }}</flux:text>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $this->money($m['revenue_30d_minor']) }}</p>
        </div>
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:text>{{ __('Setup fees received') }}</flux:text>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $this->money($m['setup_fees_minor']) }}</p>
        </div>
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:text>{{ __('Open demo requests') }}</flux:text>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $m['open_leads'] }}</p>
        </div>
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:text>{{ __('Clinics') }}</flux:text>
            <p class="mt-1 text-2xl font-semibold tabular-nums" data-test="admin-clinics-count">{{ $m['clinics'] }}</p>
            <flux:text size="sm">{{ __(':count new in 30 days', ['count' => $m['new_clinics_30d']]) }}</flux:text>
        </div>
        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <flux:text>{{ __('Cancellations in 30 days') }}</flux:text>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $m['canceled_30d'] }}</p>
        </div>
    </div>

    <div class="mt-6 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <flux:heading size="lg">{{ __('Clinics by subscription status') }}</flux:heading>
        <dl class="mt-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-7">
            @foreach (SubscriptionStatus::cases() as $status)
                <div class="rounded-lg bg-zinc-50 p-3 dark:bg-zinc-800">
                    <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ $status->label() }}</dt>
                    <dd class="mt-1 text-xl font-semibold tabular-nums">
                        <a href="{{ route('admin.clinics', ['status' => $status->value]) }}" wire:navigate class="hover:underline">{{ $m['by_status'][$status->value] }}</a>
                    </dd>
                </div>
            @endforeach
        </dl>
    </div>

    <div class="mt-6 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <flux:heading size="lg">{{ __('Latest admin actions') }}</flux:heading>
        @if ($this->recentActions->isEmpty())
            <flux:text class="mt-2">{{ __('No admin actions yet.') }}</flux:text>
        @else
            <ul class="mt-3 divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                @foreach ($this->recentActions as $log)
                    <li class="py-2">
                        <span class="font-medium">{{ $log->action }}</span>
                        &middot; {{ $log->team->name ?? '-' }}
                        &middot; {{ $log->user->name ?? '-' }}
                        &middot; {{ $log->created_at?->isoFormat('L LT') }}
                        @if ($log->reason)
                            <span class="block text-zinc-600 dark:text-zinc-400">{{ $log->reason }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
