<?php

namespace App\Models;

use App\Concerns\GeneratesUniqueTeamSlugs;
use App\Enums\BrandColor;
use App\Enums\TeamRole;
use App\Enums\WhatsAppMessageKind;
use App\Support\PhoneNumber;
use Database\Factories\TeamFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property bool $is_personal
 * @property string $timezone
 * @property string|null $contact_email
 * @property string $locale
 * @property string $currency
 * @property int $minimum_lead_time_minutes
 * @property int $booking_horizon_days
 * @property int $cancellation_cutoff_minutes
 * @property int $reminder_lead_time_hours
 * @property bool $requires_approval
 * @property string|null $phone
 * @property string|null $address_line
 * @property string|null $address_city
 * @property string|null $address_state
 * @property string|null $address_postal_code
 * @property string|null $logo_path
 * @property BrandColor $brand_color
 * @property array<int, array{open: bool, start: string, end: string}>|null $opening_hours
 * @property string|null $description
 * @property string|null $whatsapp
 * @property string|null $cover_photo_path
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property bool $whatsapp_enabled
 * @property string|null $whatsapp_phone_number_id
 * @property string|null $whatsapp_access_token
 * @property string $whatsapp_template_language
 * @property string|null $whatsapp_template_confirmation
 * @property string|null $whatsapp_template_reminder
 * @property string|null $whatsapp_template_cancellation
 * @property bool $is_demo
 * @property Carbon|null $onboarding_completed_at
 * @property-read Collection<int, ClinicPhoto> $photos
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Collection<int, TeamInvitation> $invitations
 * @property-read Collection<int, Membership> $memberships
 * @property-read Collection<int, User> $members
 */
#[Fillable([
    'name',
    'slug',
    'is_personal',
    'timezone',
    'contact_email',
    'locale',
    'currency',
    'minimum_lead_time_minutes',
    'booking_horizon_days',
    'cancellation_cutoff_minutes',
    'reminder_lead_time_hours',
    'requires_approval',
    'phone',
    'address_line',
    'address_city',
    'address_state',
    'address_postal_code',
    'logo_path',
    'brand_color',
    'opening_hours',
    'description',
    'whatsapp',
    'cover_photo_path',
    'seo_title',
    'seo_description',
    'whatsapp_enabled',
    'whatsapp_phone_number_id',
    'whatsapp_access_token',
    'whatsapp_template_language',
    'whatsapp_template_confirmation',
    'whatsapp_template_reminder',
    'whatsapp_template_cancellation',
])]
class Team extends Model
{
    /**
     * The WhatsApp access token is a credential: never serialised.
     *
     * @var list<string>
     */
    protected $hidden = ['whatsapp_access_token'];

    /** @use HasFactory<TeamFactory> */
    use GeneratesUniqueTeamSlugs, HasFactory, SoftDeletes;

    /**
     * In-memory defaults mirroring the database defaults (FR-TENANT-8), so
     * a freshly created model carries the booking policy without a refresh.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'timezone' => 'America/Sao_Paulo',
        'locale' => 'pt_BR',
        'currency' => 'BRL',
        'minimum_lead_time_minutes' => 120,
        'booking_horizon_days' => 60,
        'cancellation_cutoff_minutes' => 120,
        'reminder_lead_time_hours' => 24,
        'requires_approval' => false,
        'brand_color' => 'gold',
        'whatsapp_enabled' => false,
        'whatsapp_template_language' => 'pt_BR',
    ];

    /**
     * Bootstrap the model and its traits.
     *
     * The slug is generated once at creation and stays stable on rename so
     * shared booking URLs never silently break (FR-BOOK-1); it only changes
     * when explicitly edited in the tenant settings (FR-TENANT-8).
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (Team $team) {
            if (empty($team->slug)) {
                $team->slug = static::generateUniqueTeamSlug($team->name);
            }
        });
    }

    /**
     * Get the team owner.
     */
    public function owner(): ?User
    {
        return $this->members()
            ->wherePivot('role', TeamRole::Owner->value)
            ->first();
    }

    /**
     * Determine if the given user is the only owner of this team
     * (FR-TENANT-9: a team always keeps at least one owner).
     */
    public function isLastOwner(User $user): bool
    {
        $owners = $this->memberships()
            ->where('role', TeamRole::Owner->value)
            ->pluck('user_id');

        return $owners->count() === 1 && $owners->first() === $user->id;
    }

    /**
     * Get all members of this team.
     *
     * @return BelongsToMany<User, $this, Membership, 'pivot'>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'team_members', 'team_id', 'user_id')
            ->using(Membership::class)
            ->withPivot(['role'])
            ->withTimestamps();
    }

    /**
     * Get all memberships for this team.
     *
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * Get all invitations for this team.
     *
     * @return HasMany<TeamInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(TeamInvitation::class);
    }

    /**
     * Public URL of the clinic logo, or null when none was uploaded.
     */
    public function logoUrl(): ?string
    {
        return $this->logo_path === null ? null : Storage::disk(config('filesystems.public_images_disk', 'public'))->url($this->logo_path);
    }

    /**
     * Public URL of the cover photo shown at the top of the clinic page.
     */
    public function coverUrl(): ?string
    {
        return $this->cover_photo_path === null ? null : Storage::disk(config('filesystems.public_images_disk', 'public'))->url($this->cover_photo_path);
    }

    /**
     * The clinic's public gallery, in display order.
     *
     * @return HasMany<ClinicPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(ClinicPhoto::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Click-to-chat link to the clinic's WhatsApp, with a prefilled message.
     */
    public function whatsAppLink(?string $message = null): ?string
    {
        return PhoneNumber::whatsAppLink($this->whatsapp, $message ?? __('Hello! I found :clinic on Belivya and would like more information.', ['clinic' => $this->name]));
    }

    /**
     * Whether automatic WhatsApp messages can be sent: enabled and the
     * Cloud API credentials are present.
     */
    public function whatsAppApiReady(): bool
    {
        return $this->whatsapp_enabled
            && filled($this->whatsapp_phone_number_id)
            && filled($this->whatsapp_access_token);
    }

    /**
     * Template configured for a message kind, or null when not set up.
     */
    public function whatsAppTemplate(WhatsAppMessageKind $kind): ?string
    {
        $template = match ($kind) {
            WhatsAppMessageKind::Confirmation => $this->whatsapp_template_confirmation,
            WhatsAppMessageKind::Reminder => $this->whatsapp_template_reminder,
            WhatsAppMessageKind::Cancellation => $this->whatsapp_template_cancellation,
        };

        return filled($template) ? $template : null;
    }

    /**
     * Search engine title for the public page.
     */
    public function seoTitle(): string
    {
        if (filled($this->seo_title)) {
            return $this->seo_title;
        }

        return $this->address_city
            ? __(':clinic | Aesthetic clinic in :city', ['clinic' => $this->name, 'city' => $this->address_city])
            : __(':clinic | Book online', ['clinic' => $this->name]);
    }

    /**
     * Search engine description for the public page (max ~160 chars).
     *
     * @param  list<string>  $serviceNames
     */
    public function seoDescription(array $serviceNames = []): string
    {
        if (filled($this->seo_description)) {
            return $this->seo_description;
        }

        if (filled($this->description)) {
            return Str::limit(preg_replace('/\s+/', ' ', strip_tags($this->description)) ?? '', 157);
        }

        $services = collect($serviceNames)->take(3)->implode(', ');

        return Str::limit(trim(__('Book online at :clinic', ['clinic' => $this->name])
            .($services !== '' ? ': '.$services : '')
            .($this->address_city ? ' - '.$this->address_city : '').'.'), 157);
    }

    /**
     * One-line postal address for display, or null when nothing is filled.
     */
    public function formattedAddress(): ?string
    {
        $cityState = collect([$this->address_city, $this->address_state])->filter()->implode(' - ');

        $parts = collect([$this->address_line, $cityState, $this->address_postal_code])->filter();

        return $parts->isEmpty() ? null : $parts->implode(', ');
    }

    /**
     * Opening hours normalised to all seven ISO weekdays (1 = Monday).
     *
     * @return array<int, array{open: bool, start: string, end: string}>
     */
    public function weeklyOpeningHours(): array
    {
        $stored = $this->opening_hours ?? [];

        $hours = [];

        foreach (range(1, 7) as $weekday) {
            $day = $stored[$weekday] ?? $stored[(string) $weekday] ?? null;

            $hours[$weekday] = [
                'open' => (bool) ($day['open'] ?? false),
                'start' => (string) ($day['start'] ?? '09:00'),
                'end' => (string) ($day['end'] ?? '18:00'),
            ];
        }

        return $hours;
    }

    public function hasOpeningHours(): bool
    {
        return $this->opening_hours !== null
            && collect($this->weeklyOpeningHours())->contains(fn (array $day): bool => $day['open']);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_personal' => 'boolean',
            'minimum_lead_time_minutes' => 'integer',
            'booking_horizon_days' => 'integer',
            'cancellation_cutoff_minutes' => 'integer',
            'reminder_lead_time_hours' => 'integer',
            'requires_approval' => 'boolean',
            'brand_color' => BrandColor::class,
            'opening_hours' => 'array',
            'whatsapp_enabled' => 'boolean',
            'whatsapp_access_token' => 'encrypted',
            'is_demo' => 'boolean',
            'onboarding_completed_at' => 'datetime',
        ];
    }

    /**
     * Get the route key for the model.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
