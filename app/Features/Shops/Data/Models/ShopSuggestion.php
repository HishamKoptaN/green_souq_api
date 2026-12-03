<?php

namespace App\Features\Shops\Data\Models;

use Illuminate\Database\Eloquent\Model;

class ShopSuggestion extends Model
{
    protected $fillable = [
        'name', 'phone', 'address', 'latitude', 'longitude',
        'suggested_by', 'claimed_by',
    ];
}
