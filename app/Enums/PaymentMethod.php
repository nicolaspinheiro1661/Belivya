<?php

namespace App\Enums;

/**
 * How a transaction was paid, as commonly used by Brazilian clinics.
 */
enum PaymentMethod: string
{
    case Pix = 'pix';
    case CreditCard = 'credit_card';
    case DebitCard = 'debit_card';
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case BankSlip = 'bank_slip';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Pix => 'Pix',
            self::CreditCard => __('Credit card'),
            self::DebitCard => __('Debit card'),
            self::Cash => __('Cash'),
            self::BankTransfer => __('Bank transfer'),
            self::BankSlip => __('Bank slip'),
            self::Other => __('Other'),
        };
    }
}
