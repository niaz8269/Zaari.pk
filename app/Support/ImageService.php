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
        self::makeVariants($path);

        return $path;
    }

    /** Widths of the smaller copies served through srcset. */
    public const WIDTHS = [480, 800, 1200];

    public static function variantPath(string $path, int $w): string
    {
        return preg_replace('/\.[A-Za-z0-9]+$/', ".w{$w}.webp", $path);
    }

    /**
     * Write smaller WebP copies (name.w480.webp ...) next to a stored image. Only widths below the
     * original are written; existing ones are kept. Returns how many files were created.
     */
    public static function makeVariants(string $path, bool $force = false): int
    {
        if (! self::available() || preg_match('/\.w\d+\.webp$/', $path)) {
            return 0;
        }
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return 0;
        }
        $bin = (string) $disk->get($path);
        $img = @imagecreatefromstring($bin);
        if (! $img) {
            return 0;
        }
        if (function_exists('exif_read_data') && str_starts_with($bin, "\xFF\xD8")) {
            $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bin));
            $rot = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 0] ?? 0;
            if ($rot && ($r = imagerotate($img, $rot, 0))) {
                $img = $r;
            }
        }
        $w = imagesx($img);
        $h = imagesy($img);
        imagepalettetotruecolor($img);
        $made = 0;
        foreach (self::WIDTHS as $target) {
            $to = self::variantPath($path, $target);
            if ($target >= $w || (! $force && $disk->exists($to))) {
                continue;
            }
            $small = imagescale($img, $target, (int) round($h * $target / $w), IMG_BICUBIC);
            if (! $small) {
                continue;
            }
            ob_start();
            imagewebp($small, null, 78);
            $disk->put($to, ob_get_clean());
            unset($small);
            $made++;
        }

        return $made;
    }
}
