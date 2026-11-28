<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores user-uploaded images (logos, professional photos, procedure
 * images) on the public disk under a per-clinic folder with a random
 * name, and removes replaced files. Only raster formats are accepted by
 * the callers' validation (no SVG, which could carry scripts).
 */
final class PublicImage
{
    /**
     * Validation rules shared by every image upload.
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=5000,max_height=5000'];
    }

    public static function store(UploadedFile $file, int $teamId, string $folder): string
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');

        $path = $file->storeAs(
            sprintf('clinics/%d/%s', $teamId, $folder),
            Str::random(32).'.'.$extension,
            'public',
        );

        if ($path === false) {
            throw new \RuntimeException('The image could not be stored.');
        }

        return $path;
    }

    public static function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk('public')->delete($path);
        }
    }
}
