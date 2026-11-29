<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Who did what in the platform admin panel (suspensions, reactivations,
 * plan and price changes...). Not tenant-owned.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $team_id
 * @property string $action
 * @property string|null $reason
 * @property array<string, mixed>|null $details
 * @property Carbon|null $created_at
 * @property-read User|null $user
 * @property-read Team|null $team
 */
#[Fillable(['user_id', 'team_id', 'action', 'reason', 'details'])]
class AdminAuditLog extends Model
{
    /**
     * @param  array<string, mixed>  $details
     */
    public static function record(string $action, ?Team $team = null, ?string $reason = null, array $details = []): self
    {
        return self::query()->create([
            'user_id' => Auth::id(),
            'team_id' => $team?->id,
            'action' => $action,
            'reason' => $reason,
            'details' => $details === [] ? null : $details,
        ]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['details' => 'array'];
    }
}
