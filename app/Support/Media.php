<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class Media
{
    /** Resolve a stored path to a public URL. "placeholder:<hex>" renders a branded SVG placeholder. */
    public static function url(?string $path): string
    {
        if (! $path) {
            return url('/placeholder/d8d0c0.svg');
        }
        if (str_starts_with($path, 'placeholder:')) {
            return url('/placeholder/'.substr($path, 12).'.svg');
        }
        if (str_starts_with($path, 'http') || str_starts_with($path, '/')) {
            return $path;
        }
        if (str_starts_with($path, 'brand/')) {
            return asset($path);
        }

        return Storage::disk('public')->url($path);
    }

    /** Is this a file on the public disk (so smaller copies may exist)? */
    private static function onDisk(?string $path): bool
    {
        return $path && ! str_starts_with($path, 'placeholder:') && ! str_starts_with($path, 'http')
            && ! str_starts_with($path, '/') && ! str_starts_with($path, 'brand/') && ! str_ends_with($path, '.svg');
    }

    /** Original width and the smaller copies that exist: ['w' => 1600, 'v' => [480 => url, ...]]. Cached briefly. */
    public static function variants(?string $path): array
    {
        if (! self::onDisk($path)) {
            return ['w' => 0, 'v' => []];
        }

        return \Illuminate\Support\Facades\Cache::remember('imgv:'.$path, 600, function () use ($path) {
            $disk = Storage::disk('public');
            $v = [];
            foreach (ImageService::WIDTHS as $w) {
                $p = ImageService::variantPath($path, $w);
                if ($disk->exists($p)) {
                    $v[$w] = $disk->url($p);
                }
            }
            $size = $v && $disk->exists($path) ? @getimagesize($disk->path($path)) : false;

            return ['w' => $size[0] ?? 0, 'v' => $v];
        });
    }

    /** srcset value (smaller copies plus the original), or '' when there are no smaller copies. */
    public static function srcset(?string $path): string
    {
        $i = self::variants($path);
        if (! $i['v'] || ! $i['w']) {
            return '';
        }
        $parts = [];
        foreach ($i['v'] as $w => $u) {
            $parts[] = $u.' '.$w.'w';
        }
        $parts[] = self::url($path).' '.$i['w'].'w';

        return implode(', ', $parts);
    }

    /** Smallest copy at least $min px wide, or the original. For thumbnails. */
    public static function small(?string $path, int $min = 480): string
    {
        foreach (self::variants($path)['v'] as $w => $u) {
            if ($w >= $min) {
                return $u;
            }
        }

        return self::url($path);
    }

    /** Ready-to-print srcset and sizes attributes, or ''. */
    public static function set(?string $path, string $sizes): string
    {
        $s = self::srcset($path);

        return $s === '' ? '' : 'srcset="'.e($s).'" sizes="'.e($sizes).'"';
    }
}
