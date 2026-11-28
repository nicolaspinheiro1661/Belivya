<?php

namespace App\Enums;

/**
 * Settlement state of a financial transaction: only paid transactions
 * count as realised revenue or expense in the indicators.
 */
enum TransactionStatus: string
{
    case Paid = 'paid';
    case Pending = 'pending';

    public function label(): string
    {
        return match ($this) {
            self::Paid => __('Paid'),
            self::Pending => __('Pending'),
        };
    }
}
