<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use SoftDeletes;

    protected $guarded = [];
    protected $hidden = ['opt_out_token', 'consent_ip_hash'];
    protected $casts = [
        'marketing_consent' => 'boolean', 'first_seen_at' => 'datetime', 'last_submission_at' => 'datetime', 'last_contacted_at' => 'datetime',
        'next_follow_up_at' => 'datetime', 'converted_at' => 'datetime', 'contact_consent_at' => 'datetime', 'marketing_consent_at' => 'datetime', 'opted_out_at' => 'datetime',
    ];

    public function categories(): HasMany { return $this->hasMany(LeadCategory::class); }
    public function brands(): HasMany { return $this->hasMany(LeadBrand::class); }
    public function submissions(): HasMany { return $this->hasMany(LeadSubmission::class); }
    public function activities(): HasMany { return $this->hasMany(LeadActivity::class)->latest('id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function messages(): HasMany { return $this->hasMany(LeadMessage::class); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }

    /** True only while the person has actively agreed to promotional messages and has not opted out. */
    public function canReceiveMarketing(): bool
    {
        return $this->marketing_consent && ! $this->opted_out_at && ! $this->trashed();
    }

    public function getStatusLabelAttribute(): string { return config("leads.statuses.{$this->status}.label", ucfirst($this->status)); }
    public function getPhoneDisplayAttribute(): string { return Phone::display($this->phone_e164); }
    public function getWhatsappUrlAttribute(): string { return 'https://wa.me/'.Phone::wa($this->phone_e164); }
    public function getBudgetLabelAttribute(): ?string { return config("leads.budgets.{$this->budget_band}.label"); }
    public function getCategoryKeysAttribute(): array { return $this->categories->pluck('key')->all(); }
    public function getBrandKeysAttribute(): array { return $this->brands->pluck('key')->all(); }
}
