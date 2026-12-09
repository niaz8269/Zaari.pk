<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ShowroomSection extends Model
{
    /** Display layouts. Each is a ready-made arrangement; positions are never typed in. */
    public const LAYOUTS = [
        'standard' => ['Standard', 'The first product on the central stand, up to 12 more on the three shelves (eye level first).'],
        'gallery' => ['Gallery', 'The first product on the stand and only the eye-level shelf filled (5 products in all). Fewer pairs, more room around each.'],
        'shelves' => ['Shelves only', 'No feature stand: up to 12 products across the shelves, eye level first. Best for a department of equal pairs.'],
    ];

    protected $guarded = [];
    protected $casts = ['rule' => 'array', 'is_active' => 'boolean'];

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'showroom_section_products')->withPivot('position')->orderByPivot('position');
    }
}
