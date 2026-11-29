<?php

namespace App\Actions\Admin;

use App\Actions\Billing\SubscriptionManager;
use App\Enums\SubscriptionStatus;
use App\Models\AdminAuditLog;
use App\Models\Subscription;
use App\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Account actions the platform owner takes in the admin panel, under the
 * contract terms: suspend and reactivate a clinic, extend a trial, waive
 * the setup fee, set the plan. Every action requires a reason where it
 * affects the customer and is written to the admin audit log.
 */
class ClinicAccountManager
{
    public function __construct(private SubscriptionManager $subscriptions) {}

    public function suspend(Team $team, string $reason): Subscription
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($team, $reason): Subscription {
            $subscription = $this->subscriptions->for($team);

            if ($subscription->status === SubscriptionStatus::Suspended && $subscription->suspension_reason !== null) {
                throw ValidationException::withMessages(['reason' => __('This clinic is already suspended.')]);
            }

            $subscription->forceFill([
                'status_before_suspension' => $subscription->status->value,
                'status' => SubscriptionStatus::Suspended,
                'suspension_reason' => $reason,
            ])->save();

            AdminAuditLog::record('clinic.suspended', $team, $reason, ['previous_status' => $subscription->status_before_suspension]);

            return $subscription;
        });
    }

    public function reactivate(Team $team, string $reason): Subscription
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($team, $reason): Subscription {
            $subscription = $this->subscriptions->for($team);

            if ($subscription->status !== SubscriptionStatus::Suspended) {
                throw ValidationException::withMessages(['reason' => __('This clinic is not suspended.')]);
            }

            $restored = SubscriptionStatus::tryFrom((string) $subscription->status_before_suspension) ?? SubscriptionStatus::Active;

            // A clinic suspended for non-payment by the automatic rules goes
            // back to Active only through a confirmed payment; the owner's
            // reactivation restores the status it had before.
            $subscription->forceFill([
                'status' => $restored === SubscriptionStatus::Suspended ? SubscriptionStatus::Active : $restored,
                'status_before_suspension' => null,
                'suspension_reason' => null,
                'grace_ends_at' => $restored === SubscriptionStatus::PastDue ? now()->addDays((int) config('belivya.billing.grace_days', 7)) : $subscription->grace_ends_at,
            ])->save();

            AdminAuditLog::record('clinic.reactivated', $team, $reason, ['status' => $subscription->status->value]);

            return $subscription;
        });
    }

    public function extendTrial(Team $team, int $days, string $reason): Subscription
    {
        $this->requireReason($reason);

        if ($days < 1 || $days > 90) {
            throw ValidationException::withMessages(['days' => __('Choose between 1 and 90 days.')]);
        }

        $subscription = $this->subscriptions->for($team);

        if (! in_array($subscription->status, [SubscriptionStatus::Trialing, SubscriptionStatus::Pending, SubscriptionStatus::Expired], true)) {
            throw ValidationException::withMessages(['days' => __('Only clinics in trial (or with an expired trial) can have the trial extended.')]);
        }

        $base = $subscription->trial_ends_at !== null && $subscription->trial_ends_at->isFuture() ? $subscription->trial_ends_at : now();

        $subscription->forceFill([
            'trial_ends_at' => $base->addDays($days),
            'status' => $subscription->status === SubscriptionStatus::Expired ? SubscriptionStatus::Trialing : $subscription->status,
        ])->save();

        AdminAuditLog::record('clinic.trial_extended', $team, $reason, ['days' => $days, 'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String()]);

        return $subscription;
    }

    public function waiveSetupFee(Team $team, string $reason): Subscription
    {
        $this->requireReason($reason);

        $subscription = $this->subscriptions->for($team);

        if ($subscription->setup_fee_paid_at !== null || $subscription->setup_fee_waived_at !== null) {
            throw ValidationException::withMessages(['reason' => __('The setup fee is already settled for this clinic.')]);
        }

        $subscription->forceFill(['setup_fee_waived_at' => now()])->save();

        AdminAuditLog::record('clinic.setup_fee_waived', $team, $reason);

        return $subscription;
    }

    private function requireReason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw ValidationException::withMessages(['reason' => __('Describe the reason (at least 5 characters). It is recorded in the audit log.')]);
        }
    }
}
