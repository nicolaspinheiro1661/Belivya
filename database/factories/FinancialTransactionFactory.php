<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\FinancialTransaction;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinancialTransaction>
 */
class FinancialTransactionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'type' => TransactionType::Income,
            'status' => TransactionStatus::Paid,
            'category' => 'Procedure',
            'description' => fake()->sentence(3),
            'amount_minor' => fake()->numberBetween(5000, 50000),
            'occurred_on' => now()->toDateString(),
            'payment_method' => PaymentMethod::Pix,
        ];
    }

    public function expense(): static
    {
        return $this->state(fn (): array => [
            'type' => TransactionType::Expense,
            'category' => 'Supplies',
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (): array => ['status' => TransactionStatus::Pending]);
    }
}
