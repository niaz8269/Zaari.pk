<?php

namespace App\Support;

use App\Models\Setting;

/** Showroom switches and wording. A value saved in the admin wins; otherwise the default in config/showroom.php applies. */
class Showroom
{
    protected static function flag(string $key, bool $default): bool
    {
        return (bool) (int) Setting::get($key, $default ? 1 : 0);
    }

    public static function enabled(): bool { return static::flag('showroom_enabled', (bool) config('showroom.enabled')); }
    public static function audio(): bool { return static::flag('showroom_audio', (bool) config('showroom.audio')); }
    public static function title(): string { return (string) Setting::get('showroom_title', config('showroom.title')); }
    public static function subtitle(): string { return (string) Setting::get('showroom_subtitle', config('showroom.subtitle')); }
    public static function screenText(): string { return (string) Setting::get('showroom_screen_text', config('showroom.screen_text')); }
    /** Public URL of the uploaded music track, or '' for the built-in ambient sound. */
    public static function music(): string { $p = Setting::get('showroom_music'); return $p ? Media::url($p) : ''; }
    public static function banner(): ?string { $p = Setting::get('showroom_banner'); return $p ? Media::url($p) : null; }

    /** Store-wide lighting looks. The scene reads the key; the numbers live in the 3D code, so a preset can never break the layout. */
    public const LIGHTING = [
        'warm' => ['Warm boutique (default)', 'The current look: soft golden light, like a high-street boutique in the evening.'],
        'bright' => ['Bright daylight', 'Cleaner, whiter and brighter. Shoe colours look truest; the mood is a little less cosy.'],
        'evening' => ['Evening spotlight', 'Dimmer room with brighter accents on the shoe walls and entrance. Moodier and more luxurious.'],
    ];

    public static function lighting(): string
    {
        $l = (string) Setting::get('showroom_lighting', 'warm');

        return array_key_exists($l, self::LIGHTING) ? $l : 'warm';
    }

    /** Starting quality for visitors who have not chosen one: auto, high, balanced or performance. */
    public static function quality(): string
    {
        $q = (string) Setting::get('showroom_quality', config('showroom.quality'));

        return in_array($q, ['auto', 'high', 'balanced', 'performance'], true) ? $q : 'auto';
    }
}
