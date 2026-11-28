<?php

namespace App\Enums;

/**
 * Lifecycle of a WhatsApp message. "sent" is recorded only when the Cloud
 * API accepted the message (returned a message id); delivered/read/failed
 * come from Meta's status webhooks. Nothing is ever marked sent locally.
 */
enum WhatsAppMessageStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => __('Queued'),
            self::Sent => __('Sent'),
            self::Delivered => __('Delivered'),
            self::Read => __('Read'),
            self::Failed => __('Failed'),
        };
    }

    /**
     * Webhook statuses only move forward (a late "sent" never overwrites
     * "read").
     */
    public function rank(): int
    {
        return match ($this) {
            self::Queued => 0,
            self::Sent => 1,
            self::Delivered => 2,
            self::Read => 3,
            self::Failed => 4,
        };
    }
}
