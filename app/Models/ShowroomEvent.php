<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShowroomEvent extends Model
{
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['created_at' => 'datetime'];

    public const EVENTS = ['view', 'enter', 'section', 'select', 'view_product', 'add_to_cart', 'wishlist', 'checkout_click', 'exit'];
}
