<?php

namespace App\Models;

use App\Enums\DataRequestStatus;
use App\Enums\DataRequestType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * A data subject request (LGPD art. 18) sent to one clinic: access,
 * correction or deletion of the requester's data. Tenant-owned.
 *
 * @property int $id
 * @property int $team_id
 * @property DataRequestType $type
 * @property DataRequestStatus $status
 * @property string $requester_name
 * @property string $requester_email
 * @property string|null $message
 * @property string $verification_token_hash
 * @property Carbon|null $verified_at
 * @property Carbon|null $resolved_at
 * @property int|null $resolved_by
 * @property string|null $resolution_note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 */
#[Fillable([
    'team_id',
    'type',
    'status',
    'requester_name',
    'requester_email',
    'message',
    'verification_token_hash',
    'verified_at',
    'resolved_at',
    'resolved_by',
    'resolution_note',
])]
class DataRequest extends TenantModel
{
    /**
     * The clinic's client records that share the requester's email.
     *
     * @return Collection<int, Customer>
     */
    public function matchingCustomers(): Collection
    {
        return Customer::query()
            ->where('email', mb_strtolower(trim($this->requester_email)))
            ->get();
    }

    /**
     * Legal answer deadline, counted from the email confirmation.
     */
    public function dueAt(): ?CarbonInterface
    {
        return $this->verified_at?->addDays((int) config('belivya.privacy.response_days', 15));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DataRequestType::class,
            'status' => DataRequestStatus::class,
            'verified_at' => 'datetime',
            'resolved_at' => 'datetime',
            // Free text from the requester; may describe health matters.
            'message' => 'encrypted',
        ];
    }
}
