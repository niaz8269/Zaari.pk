<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeadCampaign extends Model
{
    protected $guarded = [];
    protected $casts = ['launched_at' => 'datetime', 'completed_at' => 'datetime'];

    public function product(): BelongsTo { return $this->belongsTo(Product::class)->withTrashed(); }
    public function messages(): HasMany { return $this->hasMany(LeadMessage::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
