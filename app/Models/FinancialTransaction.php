<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use Database\Factories\FinancialTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * A registered income (payment) or expense of a clinic (Belivya finance
 * module). Tenant-owned: the fail-closed tenant scope applies.
 *
 * @property int $id
 * @property int $team_id
 * @property TransactionType $type
 * @property TransactionStatus $status
 * @property string $category
 * @property string $description
 * @property int $amount_minor
 * @property Carbon $occurred_on
 * @property PaymentMethod|null $payment_method
 * @property int|null $appointment_id
 * @property int|null $customer_id
 * @property int|null $staff_id
 * @property int|null $created_by
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 * @property-read Appointment|null $appointment
 * @property-read Customer|null $customer
 * @property-read Staff|null $staff
 */
#[Fillable([
    'team_id',
    'type',
    'status',
    'category',
    'description',
    'amount_minor',
    'occurred_on',
    'payment_method',
    'appointment_id',
    'customer_id',
    'staff_id',
    'created_by',
    'notes',
])]
class FinancialTransaction extends TenantModel
{
    /** @use HasFactory<FinancialTransactionFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /**
     * Only settled transactions count in the indicators.
     *
     * @param  Builder<FinancialTransaction>  $query
     */
    public function scopePaid(Builder $query): void
    {
        $query->where('status', TransactionStatus::Paid);
    }

    /**
     * @param  Builder<FinancialTransaction>  $query
     */
    public function scopeIncome(Builder $query): void
    {
        $query->where('type', TransactionType::Income);
    }

    /**
     * @param  Builder<FinancialTransaction>  $query
     */
    public function scopeExpense(Builder $query): void
    {
        $query->where('type', TransactionType::Expense);
    }

    public function formattedAmount(string $currency): string
    {
        return self::money($this->amount_minor, $currency);
    }

    /**
     * Format an amount in minor units for display in the team currency.
     */
    public static function money(int $amountMinor, string $currency): string
    {
        return (string) Number::currency($amountMinor / 100, in: $currency, locale: app()->getLocale());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'status' => TransactionStatus::class,
            'payment_method' => PaymentMethod::class,
            'amount_minor' => 'integer',
            'occurred_on' => 'date',
            'notes' => 'encrypted',
        ];
    }
}
