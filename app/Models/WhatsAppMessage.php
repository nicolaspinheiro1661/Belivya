<?php

namespace App\Models;

use App\Enums\WhatsAppMessageKind;
use App\Enums\WhatsAppMessageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Audit row for one WhatsApp template message (Belivya phase 3): created
 * when a message is queued, updated with the Cloud API answer and later by
 * Meta's status webhooks. It is the only source for "sent" in the UI.
 *
 * @property int $id
 * @property int $team_id
 * @property int|null $appointment_id
 * @property int|null $customer_id
 * @property WhatsAppMessageKind $kind
 * @property string $to_phone
 * @property string $template
 * @property WhatsAppMessageStatus $status
 * @property string|null $provider_message_id
 * @property string|null $error
 * @property Carbon|null $sent_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $read_at
 * @property Carbon|null $failed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 * @property-read Appointment|null $appointment
 * @property-read Customer|null $customer
 */
#[Fillable([
    'team_id',
    'appointment_id',
    'customer_id',
    'kind',
    'to_phone',
    'template',
    'status',
    'provider_message_id',
    'error',
    'sent_at',
    'delivered_at',
    'read_at',
    'failed_at',
])]
class WhatsAppMessage extends TenantModel
{
    protected $table = 'whatsapp_messages';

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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => WhatsAppMessageKind::class,
            'status' => WhatsAppMessageStatus::class,
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }
}
