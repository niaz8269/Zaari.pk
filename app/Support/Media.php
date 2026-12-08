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
}
