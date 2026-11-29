<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A sales lead: a clinic asking for a demonstration on the landing page.
 * Platform-level (not tenant-owned); visible only in the admin panel.
 *
 * @property int $id
 * @property string $name
 * @property string $clinic_name
 * @property string $email
 * @property string $phone
 * @property string|null $city
 * @property string|null $professionals
 * @property string|null $message
 * @property string $status new|contacted|demo_scheduled|won|lost
 * @property string|null $internal_note
 * @property Carbon $contact_consent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'clinic_name', 'email', 'phone', 'city', 'professionals', 'message', 'status', 'internal_note', 'contact_consent_at'])]
class DemoRequest extends Model
{
    public const array STATUSES = ['new', 'contacted', 'demo_scheduled', 'won', 'lost'];

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'new' => __('New'),
            'contacted' => __('Contacted'),
            'demo_scheduled' => __('Demo scheduled'),
            'won' => __('Closed (won)'),
            'lost' => __('Lost'),
            default => $status,
        };
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contact_consent_at' => 'datetime',
            // Free text from the prospect.
            'message' => 'encrypted',
        ];
    }
}
