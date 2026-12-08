<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    public static function all_(): array
    {
        // Read once per request: with the database cache driver every Cache::get is an SQL query, and pages call setting() 20+ times.
        if (app()->bound('zaari.settings')) return app('zaari.settings');

        return app()->instance('zaari.settings', Cache::rememberForever('settings.all', fn () => static::query()->pluck('value', 'key')->all()));
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = static::all_();

        return array_key_exists($key, $all) && $all[$key] !== null && $all[$key] !== '' ? $all[$key] : (config('zaari.defaults.'.$key) ?? $default);
    }

    /** Forget cached settings (used after admin saves content that settings depend on). */
    public static function flush(): void
    {
        Cache::forget('settings.all');
        app()->forgetInstance('zaari.settings');
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('settings.all');
        app()->forgetInstance('zaari.settings');
    }
}
