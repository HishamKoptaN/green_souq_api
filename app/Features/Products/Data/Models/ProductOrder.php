<?php

namespace App\Features\Products\Data\Models;

use Illuminate\Database\Eloquent\Model;

class ProductOrder extends Model
{
    protected $fillable = ['product_id', 'user_id', 'quantity', 'status', 'reason'];
}
