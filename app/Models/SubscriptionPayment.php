<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One subscription charge as reported by Mercado Pago (read from its API,
 * never from the browser). Unique per provider payment id, so repeated
 * webhooks update the same row.
 *
 * @property int $id
 * @property int $team_id
 * @property int $subscription_id
 * @property string $provider_payment_id
 * @property int $amount_minor
 * @property string $status approved|pending|rejected|refunded
 * @property string|null $provider_status
 * @property Carbon|null $paid_at
 * @property string $kind monthly|setup
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Subscription $subscription
 */
#[Fillable(['team_id', 'subscription_id', 'provider_payment_id', 'amount_minor', 'status', 'provider_status', 'paid_at', 'kind'])]
class SubscriptionPayment extends TenantModel
{
    /**
     * @return BelongsTo<Subscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'paid_at' => 'datetime',
        ];
    }
}
