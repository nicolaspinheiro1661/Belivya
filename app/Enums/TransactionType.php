<?php

namespace App\Enums;

/**
 * Direction of a financial transaction (Belivya finance module).
 */
enum TransactionType: string
{
    case Income = 'income';
    case Expense = 'expense';

    public function label(): string
    {
        return match ($this) {
            self::Income => __('Income'),
            self::Expense => __('Expense'),
        };
    }

    /**
     * Suggested categories offered in the form; free text is also accepted.
     *
     * @return list<string>
     */
    public function suggestedCategories(): array
    {
        return match ($this) {
            self::Income => [__('Procedure'), __('Package'), __('Product sale'), __('Other income')],
            self::Expense => [__('Rent'), __('Supplies'), __('Salaries'), __('Commissions'), __('Marketing'), __('Utilities'), __('Equipment'), __('Taxes'), __('Other expense')],
        };
    }
}
