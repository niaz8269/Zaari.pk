<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageService
{
    public static function available(): bool
    {
        return extension_loaded('gd') && function_exists('imagewebp');
    }

    /**
     * Store an uploaded image on the public disk. With GD it is downscaled to $maxWidth and
     * re-encoded as WebP (also strips metadata). Without GD the original file is stored unchanged.
     */
    public static function store(UploadedFile $file, string $dir, int $maxWidth = 1600): string
    {
        if (! self::available() || ! in_array($file->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return $file->store($dir, 'public');
        }

        $img = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $img) {
            return $file->store($dir, 'public');
        }

        // Respect camera orientation for JPEGs.
        if ($file->getMimeType() === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($file->getRealPath());
            $rot = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 0] ?? 0;
            if ($rot && ($r = imagerotate($img, $rot, 0))) {
                $img = $r;
            }
        }

        $w = imagesx($img);
        $h = imagesy($img);
        if ($w > $maxWidth) {
            $img = imagescale($img, $maxWidth, (int) round($h * $maxWidth / $w), IMG_BICUBIC);
        }
        imagepalettetotruecolor($img);
        imagealphablending($img, true);
        imagesavealpha($img, true);

        ob_start();
        imagewebp($img, null, 82);
        $data = ob_get_clean();

        $path = trim($dir, '/').'/'.Str::random(40).'.webp';
        Storage::disk('public')->put($path, $data);

        return $path;
    }
}
