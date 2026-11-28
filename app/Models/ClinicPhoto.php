<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A photo of the clinic's gallery on its public page (Belivya phase 3).
 * Tenant-owned: the fail-closed tenant scope applies.
 *
 * @property int $id
 * @property int $team_id
 * @property string $path
 * @property string|null $caption
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 */
#[Fillable(['team_id', 'path', 'caption', 'position'])]
class ClinicPhoto extends TenantModel
{
    public const int MAX_PER_CLINIC = 12;

    public function url(): string
    {
        return Storage::disk(config('filesystems.public_images_disk', 'public'))->url($this->path);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }
}
