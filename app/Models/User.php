<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    // role / is_active are never mass-assignable from request data.
    protected $guarded = ['role', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'marketing_consent' => 'boolean',
        ];
    }

    public function orders() { return $this->hasMany(Order::class); }
    public function addresses() { return $this->hasMany(Address::class); }
    public function wishlist() { return $this->hasMany(Wishlist::class); }

    public function isStaff(): bool
    {
        return $this->is_active && array_key_exists($this->role, config('zaari.roles'));
    }

    public function allows(string $permission): bool
    {
        $perms = config('zaari.roles.'.$this->role, []);

        return $this->is_active && (in_array('*', $perms, true) || in_array($permission, $perms, true));
    }
}
