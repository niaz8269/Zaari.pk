<?php

namespace App\Support;

use App\Models\AdminActivityLog;

class Admin
{
    public static function log(string $action, ?object $subject = null, ?string $description = null): void
    {
        AdminActivityLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject->id ?? null,
            'description' => $description,
            'ip' => request()->ip(),
        ]);
    }

    /** Store an uploaded image on the public disk, return its relative path. */
    public static function storeImage($file, string $dir): string
    {
        return ImageService::store($file, $dir);
    }
}
