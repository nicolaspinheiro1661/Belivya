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
 * @property Carbon|null $setup_fee_paid_at
 * @property Carbon|null $setup_fee_waived_at
 * @property string|null $setup_payment_id
 * @property string|null $status_before_suspension
 * @property string|null $suspension_reason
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
    'setup_fee_paid_at',
    'setup_fee_waived_at',
    'setup_payment_id',
    'status_before_suspension',
    'suspension_reason',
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
     * @return array{name: string, price_minor: int, setup_fee_minor: int, staff_limit: int|null, whatsapp: bool, features: list<string>, available: bool}
     */
    public function planConfig(): array
    {
        $plans = self::plans();

        if (isset($plans[$this->plan])) {
            return $plans[$this->plan];
        }

        $fallback = reset($plans);

        if ($fallback === false) {
            throw new \RuntimeException('No subscription plan is configured.');
        }

        return $fallback;
    }

    /**
     * Whether the one-time setup fee of the chosen plan is still owed.
     */
    public function setupFeeDue(?string $plan = null): bool
    {
        $config = self::plans()[$plan ?? $this->pending_plan ?? $this->plan] ?? null;

        return ($config['setup_fee_minor'] ?? 0) > 0
            && $this->setup_fee_paid_at === null
            && $this->setup_fee_waived_at === null;
    }

    /**
     * Every plan (the platform owner manages them in the admin panel).
     *
     * @return array<string, array{name: string, price_minor: int, setup_fee_minor: int, staff_limit: int|null, whatsapp: bool, features: list<string>, available: bool}>
     */
    public static function plans(): array
    {
        return Plan::catalog();
    }

    /**
     * Plans offered for sale right now.
     *
     * @return array<string, array{name: string, price_minor: int, setup_fee_minor: int, staff_limit: int|null, whatsapp: bool, features: list<string>, available: bool}>
     */
    public static function plansForSale(): array
    {
        return Plan::forSale();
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
            'setup_fee_paid_at' => 'datetime',
            'setup_fee_waived_at' => 'datetime',
        ];
    }
}
