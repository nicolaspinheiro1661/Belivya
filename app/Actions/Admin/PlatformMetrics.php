<?php

namespace App\Actions\Admin;

use App\Enums\SubscriptionStatus;
use App\Models\DemoRequest;
use App\Models\Scopes\TenantScope;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Team;

/**
 * General indicators for the platform owner, computed only from real rows:
 * demo clinics are excluded, revenue counts only payments Mercado Pago
 * reported as approved, and MRR is the monthly price of active plans.
 */
class PlatformMetrics
{
    /**
     * @return array{clinics: int, new_clinics_30d: int, by_status: array<string, int>, mrr_minor: int, revenue_30d_minor: int, setup_fees_minor: int, canceled_30d: int, open_leads: int}
     */
    public function compute(): array
    {
        $allRealTeamIds = Team::query()->where('is_demo', false)->pluck('id');

        $subscriptions = Subscription::query()
            ->withoutGlobalScope(TenantScope::class)
            ->whereIn('team_id', $allRealTeamIds)
            ->get(['id', 'team_id', 'plan', 'status', 'canceled_at']);

        $plans = Subscription::plans();

        $byStatus = [];

        foreach (SubscriptionStatus::cases() as $status) {
            $byStatus[$status->value] = $subscriptions->where('status', $status)->count();
        }

        $payments = fn () => SubscriptionPayment::query()
            ->withoutGlobalScope(TenantScope::class)
            ->whereIn('team_id', $allRealTeamIds)
            ->where('status', 'approved');

        return [
            'clinics' => $subscriptions->count(),
            'new_clinics_30d' => Team::query()->whereIn('id', $allRealTeamIds)->where('created_at', '>=', now()->subDays(30))->count(),
            'by_status' => $byStatus,
            'mrr_minor' => (int) $subscriptions
                ->where('status', SubscriptionStatus::Active)
                ->sum(fn (Subscription $subscription): int => $plans[$subscription->plan]['price_minor'] ?? 0),
            'revenue_30d_minor' => (int) $payments()->where('paid_at', '>=', now()->subDays(30))->sum('amount_minor'),
            'setup_fees_minor' => (int) $payments()->where('kind', 'setup')->sum('amount_minor'),
            'canceled_30d' => $subscriptions->filter(fn (Subscription $subscription): bool => $subscription->canceled_at !== null && $subscription->canceled_at->gte(now()->subDays(30)))->count(),
            'open_leads' => DemoRequest::query()->whereIn('status', ['new', 'contacted', 'demo_scheduled'])->count(),
        ];
    }
}
