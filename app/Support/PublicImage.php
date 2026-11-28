<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores user-uploaded images (logos, professional photos, procedure
 * images, clinic gallery and cover) on the public disk under a per-clinic
 * folder with a random name, and removes replaced files. Large photos are
 * scaled down and re-encoded so public pages stay fast on mobile data.
 * Only raster formats are accepted by the callers' validation (no SVG,
 * which could carry scripts).
 */
final class PublicImage
{
    /**
     * Validation rules shared by every image upload.
     *
     * @return list<string>
     */
    public static function rules(int $maxKilobytes = 2048): array
    {
        return ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.$maxKilobytes, 'dimensions:max_width=8000,max_height=8000'];
    }

    public static function store(UploadedFile $file, int $teamId, string $folder, int $maxDimension = 1600): string
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        $directory = sprintf('clinics/%d/%s', $teamId, $folder);
        $name = Str::random(32).'.'.$extension;

        $optimised = self::downscale($file->getRealPath(), $extension, $maxDimension);

        if ($optimised !== null) {
            Storage::disk(config('filesystems.public_images_disk', 'public'))->put($directory.'/'.$name, $optimised);

            return $directory.'/'.$name;
        }

        $path = $file->storeAs($directory, $name, config('filesystems.public_images_disk', 'public'));

        if ($path === false) {
            throw new \RuntimeException('The image could not be stored.');
        }

        return $path;
    }

    public static function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk(config('filesystems.public_images_disk', 'public'))->delete($path);
        }
    }

    /**
     * Re-encode an image no larger than $maxDimension on its longest side.
     * Returns null when GD cannot read it or no resizing is needed, in
     * which case the original file is stored unchanged.
     */
    private static function downscale(string|false $sourcePath, string $extension, int $maxDimension): ?string
    {
        if ($sourcePath === false || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $size = @getimagesize($sourcePath);

        if ($size === false || max($size[0], $size[1]) <= $maxDimension) {
            return null;
        }

        $contents = file_get_contents($sourcePath);
        $source = $contents === false ? false : @imagecreatefromstring($contents);

        if ($source === false) {
            return null;
        }

        $ratio = $maxDimension / max($size[0], $size[1]);
        $width = max(1, (int) round($size[0] * $ratio));
        $height = max(1, (int) round($size[1] * $ratio));

        $target = imagecreatetruecolor($width, $height);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);

        ob_start();

        $written = match ($extension) {
            'png' => imagepng($target, null, 7),
            'webp' => function_exists('imagewebp') && imagewebp($target, null, 82),
            default => imagejpeg($target, null, 82),
        };

        $output = (string) ob_get_clean();

        return $written && $output !== '' ? $output : null;
    }
}
