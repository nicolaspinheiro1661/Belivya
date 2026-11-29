<?php

namespace App\Actions\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Scopes\TenantScope;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Team;
use App\Services\MercadoPago\MercadoPagoClient;
use App\Services\MercadoPago\MercadoPagoException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * All subscription state changes in one place (phase 4).
 *
 * The golden rule: a clinic becomes Active only from data this server read
 * from the Mercado Pago API (after a verified webhook, or when the return
 * page asks the API itself). The browser coming back from checkout changes
 * nothing on its own.
 */
class SubscriptionManager
{
    public function __construct(private MercadoPagoClient $mercadoPago) {}

    /**
     * The clinic's subscription, starting the free trial on first use.
     */
    public function for(Team $team): Subscription
    {
        $existing = Subscription::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('team_id', $team->id)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return Subscription::query()->withoutGlobalScope(TenantScope::class)->firstOrCreate(
            ['team_id' => $team->id],
            [
                'plan' => (string) (array_key_first(Subscription::plansForSale()) ?? array_key_first(Subscription::plans())),
                'status' => SubscriptionStatus::Trialing,
                'trial_ends_at' => now()->addDays((int) config('belivya.billing.trial_days', 14)),
            ],
        );
    }

    /**
     * Start (or change) the paid plan and return the URL to send the owner
     * to. New subscriptions go through Mercado Pago's checkout; an active
     * subscription changing plan is updated through the API directly.
     *
     * @return array{redirect: string|null, changed: bool}
     *
     * @throws ValidationException
     */
    public function checkout(Team $team, string $plan, string $payerEmail): array
    {
        $plans = Subscription::plansForSale();

        if (! array_key_exists($plan, $plans)) {
            throw ValidationException::withMessages(['plan' => __('This plan is not available.')]);
        }

        $subscription = $this->for($team);
        $config = $plans[$plan];
        $reason = 'Belivya - Plano '.$config['name'];

        // The one-time setup fee is paid first (Checkout Pro); the monthly
        // subscription is started once Mercado Pago confirms it.
        if ($subscription->setupFeeDue($plan)) {
            return $this->checkoutSetupFee($team, $subscription, $plan, $config, $payerEmail);
        }

        try {
            if ($subscription->status === SubscriptionStatus::Active && $subscription->provider_subscription_id !== null) {
                $this->mercadoPago->updateSubscriptionAmount($subscription->provider_subscription_id, $reason, $config['price_minor']);

                // Mercado Pago accepted the new amount: the plan changes now
                // and the next charge uses the new price.
                $subscription->forceFill(['plan' => $plan, 'pending_plan' => null])->save();

                return ['redirect' => null, 'changed' => true];
            }

            $answer = $this->mercadoPago->createSubscription(
                reason: $reason,
                externalReference: 'team:'.$team->id,
                payerEmail: $payerEmail,
                amountMinor: $config['price_minor'],
                backUrl: route('billing.return', ['current_team' => $team->slug]),
            );
        } catch (MercadoPagoException $exception) {
            throw ValidationException::withMessages(['plan' => $exception->getMessage()]);
        }

        $initPoint = $answer['init_point'] ?? null;

        if (! is_string($initPoint) || ! is_string($answer['id'] ?? null)) {
            throw ValidationException::withMessages(['plan' => __('Mercado Pago did not return a checkout link. Please try again.')]);
        }

        $subscription->forceFill([
            'provider_subscription_id' => $answer['id'],
            'pending_plan' => $plan,
            'payer_email' => $payerEmail,
            'status' => in_array($subscription->status, [SubscriptionStatus::Trialing, SubscriptionStatus::Pending], true)
                ? SubscriptionStatus::Pending
                : $subscription->status,
        ])->save();

        return ['redirect' => $initPoint, 'changed' => false];
    }

    /**
     * @param  array{name: string, price_minor: int, setup_fee_minor: int, staff_limit: int|null, whatsapp: bool, features: list<string>, available: bool}  $config
     * @return array{redirect: string|null, changed: bool}
     *
     * @throws ValidationException
     */
    private function checkoutSetupFee(Team $team, Subscription $subscription, string $plan, array $config, string $payerEmail): array
    {
        try {
            $answer = $this->mercadoPago->createPreference(
                title: 'Belivya - Implantação ('.$config['name'].')',
                amountMinor: $config['setup_fee_minor'],
                externalReference: 'setup:team:'.$team->id.':plan:'.$plan,
                payerEmail: $payerEmail,
                returnUrl: route('billing.return', ['current_team' => $team->slug]),
                notificationUrl: route('webhooks.mercadopago'),
            );
        } catch (MercadoPagoException $exception) {
            throw ValidationException::withMessages(['plan' => $exception->getMessage()]);
        }

        $initPoint = $answer['init_point'] ?? null;

        if (! is_string($initPoint)) {
            throw ValidationException::withMessages(['plan' => __('Mercado Pago did not return a checkout link. Please try again.')]);
        }

        $subscription->forceFill(['pending_plan' => $plan, 'payer_email' => $payerEmail])->save();

        return ['redirect' => $initPoint, 'changed' => false];
    }

    /**
     * Read a one-time payment (setup fee) from Mercado Pago and record it.
     * Only an "approved" payment whose external reference names one of our
     * clinics marks the setup fee as paid.
     */
    public function recordSetupPayment(string $paymentId): ?SubscriptionPayment
    {
        $remote = $this->mercadoPago->getPayment($paymentId);

        $reference = (string) ($remote['external_reference'] ?? '');

        if (preg_match('/^setup:team:(\d+):plan:([a-z0-9_]+)$/', $reference, $match) !== 1) {
            return null;
        }

        $subscription = Subscription::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('team_id', (int) $match[1])
            ->first();

        if ($subscription === null) {
            return null;
        }

        $providerStatus = (string) ($remote['status'] ?? '');
        $status = match ($providerStatus) {
            'approved' => 'approved',
            'rejected', 'cancelled' => 'rejected',
            'refunded', 'charged_back' => 'refunded',
            default => 'pending',
        };

        return DB::transaction(function () use ($subscription, $paymentId, $remote, $status, $providerStatus): SubscriptionPayment {
            $payment = SubscriptionPayment::query()
                ->withoutGlobalScope(TenantScope::class)
                ->updateOrCreate(
                    ['provider_payment_id' => 'payment:'.$paymentId],
                    [
                        'team_id' => $subscription->team_id,
                        'subscription_id' => $subscription->id,
                        'kind' => 'setup',
                        'amount_minor' => (int) round(((float) ($remote['transaction_amount'] ?? 0)) * 100),
                        'status' => $status,
                        'provider_status' => $providerStatus,
                        'paid_at' => $status === 'approved' ? now() : null,
                    ],
                );

            if ($status === 'approved' && $subscription->setup_fee_paid_at === null) {
                $subscription->forceFill(['setup_fee_paid_at' => now(), 'setup_payment_id' => $paymentId])->save();
            } elseif ($status === 'refunded' && $subscription->setup_payment_id === $paymentId) {
                $subscription->forceFill(['setup_fee_paid_at' => null])->save();
            }

            return $payment;
        });
    }

    /**
     * Read the subscription from Mercado Pago and apply its state.
     */
    public function syncFromProvider(string $providerSubscriptionId): ?Subscription
    {
        $remote = $this->mercadoPago->getSubscription($providerSubscriptionId);

        $subscription = $this->findForRemote($providerSubscriptionId, $remote['external_reference'] ?? null);

        if ($subscription === null) {
            return null;
        }

        $nextPayment = isset($remote['next_payment_date']) && is_string($remote['next_payment_date'])
            ? CarbonImmutable::parse($remote['next_payment_date'])
            : null;

        $attributes = ['provider_subscription_id' => $providerSubscriptionId];

        // A suspension decided by the platform owner (contract terms) stays
        // until the owner reactivates the clinic in the admin panel.
        if ($subscription->status === SubscriptionStatus::Suspended && $subscription->suspension_reason !== null) {
            $subscription->forceFill([
                'status_before_suspension' => ($remote['status'] ?? null) === 'authorized' ? SubscriptionStatus::Active->value : $subscription->status_before_suspension,
            ])->save();

            return $subscription;
        }

        switch ($remote['status'] ?? null) {
            case 'authorized':
                $attributes += [
                    'status' => SubscriptionStatus::Active,
                    'plan' => $subscription->pending_plan ?? $subscription->plan,
                    'pending_plan' => null,
                    'current_period_end' => $nextPayment ?? $subscription->current_period_end,
                    'grace_ends_at' => null,
                    'canceled_at' => null,
                    'ends_at' => null,
                ];
                break;

            case 'paused':
                $attributes += [
                    'status' => SubscriptionStatus::PastDue,
                    'grace_ends_at' => $subscription->grace_ends_at ?? now()->addDays((int) config('belivya.billing.grace_days', 7)),
                ];
                break;

            case 'cancelled':
                $attributes += [
                    'status' => SubscriptionStatus::Canceled,
                    'canceled_at' => $subscription->canceled_at ?? now(),
                    // Access continues until the end of the period already paid.
                    'ends_at' => $subscription->current_period_end !== null && $subscription->current_period_end->isFuture()
                        ? $subscription->current_period_end
                        : now(),
                ];
                break;

            default:
                // "pending": the checkout was not completed; nothing changes.
                break;
        }

        $subscription->forceFill($attributes)->save();

        return $subscription;
    }

    /**
     * Record a subscription charge read from Mercado Pago and update access:
     * approved keeps or makes the clinic Active; a rejected charge starts the
     * grace period.
     */
    public function recordAuthorizedPayment(string $authorizedPaymentId): ?SubscriptionPayment
    {
        $remote = $this->mercadoPago->getAuthorizedPayment($authorizedPaymentId);

        $providerSubscriptionId = $remote['preapproval_id'] ?? null;

        if (! is_string($providerSubscriptionId)) {
            return null;
        }

        $subscription = $this->findForRemote($providerSubscriptionId, $remote['external_reference'] ?? null);

        if ($subscription === null) {
            return null;
        }

        $paymentStatus = (string) ($remote['payment']['status'] ?? '');
        $status = match (true) {
            $paymentStatus === 'approved' => 'approved',
            in_array($paymentStatus, ['rejected', 'cancelled'], true) || ($remote['status'] ?? null) === 'recycling' => 'rejected',
            in_array($paymentStatus, ['refunded', 'charged_back'], true) => 'refunded',
            default => 'pending',
        };

        $amountMinor = (int) round(((float) ($remote['transaction_amount'] ?? 0)) * 100);

        return DB::transaction(function () use ($subscription, $authorizedPaymentId, $remote, $status, $paymentStatus, $amountMinor): SubscriptionPayment {
            $payment = SubscriptionPayment::query()
                ->withoutGlobalScope(TenantScope::class)
                ->updateOrCreate(
                    ['provider_payment_id' => $authorizedPaymentId],
                    [
                        'team_id' => $subscription->team_id,
                        'subscription_id' => $subscription->id,
                        'amount_minor' => $amountMinor,
                        'status' => $status,
                        'provider_status' => $paymentStatus !== '' ? $paymentStatus : ($remote['status'] ?? null),
                        'paid_at' => $status === 'approved' ? now() : null,
                    ],
                );

            if ($status === 'approved') {
                $subscription->forceFill([
                    'status' => SubscriptionStatus::Active,
                    'plan' => $subscription->pending_plan ?? $subscription->plan,
                    'pending_plan' => null,
                    'last_payment_at' => now(),
                    'grace_ends_at' => null,
                    'current_period_end' => now()->addMonth(),
                ])->save();
            } elseif ($status === 'rejected' && $subscription->status === SubscriptionStatus::Active) {
                $subscription->forceFill([
                    'status' => SubscriptionStatus::PastDue,
                    'grace_ends_at' => now()->addDays((int) config('belivya.billing.grace_days', 7)),
                ])->save();
            }

            return $payment;
        });
    }

    /**
     * Cancel at Mercado Pago, then apply the state Mercado Pago reports.
     *
     * @throws ValidationException
     */
    public function cancel(Team $team): Subscription
    {
        $subscription = $this->for($team);

        if ($subscription->provider_subscription_id === null) {
            throw ValidationException::withMessages(['cancel' => __('There is no paid subscription to cancel.')]);
        }

        try {
            $this->mercadoPago->cancelSubscription($subscription->provider_subscription_id);

            return $this->syncFromProvider($subscription->provider_subscription_id) ?? $subscription;
        } catch (MercadoPagoException $exception) {
            throw ValidationException::withMessages(['cancel' => $exception->getMessage()]);
        }
    }

    /**
     * Daily delinquency control: end grace periods, trials and canceled
     * subscriptions whose paid period is over.
     *
     * @return array{suspended: int, expired: int}
     */
    public function enforceDeadlines(): array
    {
        $query = fn () => Subscription::query()->withoutGlobalScope(TenantScope::class);

        $suspended = $query()
            ->where('status', SubscriptionStatus::PastDue)
            ->where('grace_ends_at', '<', now())
            ->update(['status' => SubscriptionStatus::Suspended, 'updated_at' => now()]);

        $expired = $query()
            ->whereIn('status', [SubscriptionStatus::Trialing, SubscriptionStatus::Pending])
            ->where('trial_ends_at', '<', now())
            ->update(['status' => SubscriptionStatus::Expired, 'updated_at' => now()]);

        $expired += $query()
            ->where('status', SubscriptionStatus::Canceled)
            ->where('ends_at', '<', now())
            ->update(['status' => SubscriptionStatus::Expired, 'updated_at' => now()]);

        return ['suspended' => $suspended, 'expired' => $expired];
    }

    /**
     * Find our subscription for a Mercado Pago subscription, by its id or by
     * our external reference ("team:{id}").
     */
    private function findForRemote(string $providerSubscriptionId, mixed $externalReference): ?Subscription
    {
        $byId = Subscription::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('provider_subscription_id', $providerSubscriptionId)
            ->first();

        if ($byId !== null) {
            return $byId;
        }

        if (is_string($externalReference) && preg_match('/^team:(\d+)$/', $externalReference, $match) === 1) {
            return Subscription::query()
                ->withoutGlobalScope(TenantScope::class)
                ->where('team_id', (int) $match[1])
                ->first();
        }

        return null;
    }
}
