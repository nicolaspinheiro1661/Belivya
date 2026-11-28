<?php

namespace App\Enums;

/**
 * Lifecycle of a clinic subscription. Only server-side reads of Mercado
 * Pago (triggered by verified webhooks, or by the return page querying the
 * API itself) move a subscription to Active.
 */
enum SubscriptionStatus: string
{
    case Trialing = 'trialing';
    case Pending = 'pending';
    case Active = 'active';
    case PastDue = 'past_due';
    case Suspended = 'suspended';
    case Canceled = 'canceled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Trialing => __('Free trial'),
            self::Pending => __('Awaiting payment confirmation'),
            self::Active => __('Active'),
            self::PastDue => __('Payment overdue'),
            self::Suspended => __('Suspended for non-payment'),
            self::Canceled => __('Canceled'),
            self::Expired => __('Expired'),
        };
    }
}
