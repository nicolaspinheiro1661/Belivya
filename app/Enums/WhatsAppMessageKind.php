<?php

namespace App\Enums;

/**
 * Which appointment event a WhatsApp template message announces.
 */
enum WhatsAppMessageKind: string
{
    case Confirmation = 'confirmation';
    case Reminder = 'reminder';
    case Cancellation = 'cancellation';

    public function label(): string
    {
        return match ($this) {
            self::Confirmation => __('Confirmation'),
            self::Reminder => __('Reminder'),
            self::Cancellation => __('Cancellation'),
        };
    }
}
