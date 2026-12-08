<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ShowroomSection extends Model
{
    protected $guarded = [];
    protected $casts = ['rule' => 'array', 'is_active' => 'boolean'];

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'showroom_section_products')->withPivot('position')->orderByPivot('position');
    }
}
