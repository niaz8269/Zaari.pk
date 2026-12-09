<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Redirect extends Model
{
    protected $guarded = [];
    protected $casts = ['is_active' => 'boolean', 'last_hit_at' => 'datetime'];

    /** "/Shop/?a=1" becomes "/shop". Redirects match on the path only. */
    public static function normalise(string $path): string
    {
        $p = strtolower(trim(parse_url($path, PHP_URL_PATH) ?: $path));

        return '/'.trim($p, '/');
    }
}
