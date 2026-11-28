<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A clinic's commercial subscription (phase 4). Tenant-owned; webhooks
 * (no tenant context) read it without the scope by its provider id.
 *
 * @property int $id
 * @property int $team_id
 * @property string $plan
 * @property string|null $pending_plan
 * @property SubscriptionStatus $status
 * @property string $provider
 * @property string|null $provider_subscription_id
 * @property string|null $payer_email
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $current_period_end
 * @property Carbon|null $grace_ends_at
 * @property Carbon|null $last_payment_at
 * @property Carbon|null $canceled_at
 * @property Carbon|null $ends_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 */
#[Fillable([
    'team_id',
    'plan',
    'pending_plan',
    'status',
    'provider',
    'provider_subscription_id',
    'payer_email',
    'trial_ends_at',
    'current_period_end',
    'grace_ends_at',
    'last_payment_at',
    'canceled_at',
    'ends_at',
])]
class Subscription extends TenantModel
{
    /**
     * @return HasMany<SubscriptionPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    /**
     * Whether the clinic may use the paid features right now.
     */
    public function hasAccess(): bool
    {
        return match ($this->status) {
            SubscriptionStatus::Active => true,
            SubscriptionStatus::Trialing, SubscriptionStatus::Pending => $this->trial_ends_at?->isFuture() ?? false,
            SubscriptionStatus::PastDue => $this->grace_ends_at?->isFuture() ?? false,
            SubscriptionStatus::Canceled => $this->ends_at?->isFuture() ?? false,
            SubscriptionStatus::Suspended, SubscriptionStatus::Expired => false,
        };
    }

    /**
     * @return array{name: string, price_minor: int, staff_limit: int|null, whatsapp: bool, features: list<string>}
     */
    public function planConfig(): array
    {
        return self::plans()[$this->plan] ?? self::plans()['essencial'];
    }

    /**
     * @return array<string, array{name: string, price_minor: int, staff_limit: int|null, whatsapp: bool, features: list<string>}>
     */
    public static function plans(): array
    {
        return config('belivya.billing.plans');
    }

    public static function enforced(): bool
    {
        return (bool) config('belivya.billing.enforced');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'trial_ends_at' => 'datetime',
            'current_period_end' => 'datetime',
            'grace_ends_at' => 'datetime',
            'last_payment_at' => 'datetime',
            'canceled_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}
