<?php

namespace App\Enums;

/**
 * Lifecycle of a data subject request: it reaches the clinic only after the
 * requester confirmed the email address (proof the data is theirs).
 */
enum DataRequestStatus: string
{
    case Unverified = 'unverified';
    case Open = 'open';
    case Completed = 'completed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Unverified => __('Awaiting email confirmation'),
            self::Open => __('Open'),
            self::Completed => __('Completed'),
            self::Rejected => __('Rejected'),
        };
    }
}
