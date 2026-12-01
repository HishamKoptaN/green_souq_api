<?php

namespace App\Features\JobAlerts\Data\Models;

use App\Features\Users\Data\Models\User;
use Illuminate\Database\Eloquent\Model;

class JobAlert extends Model
{
    protected $fillable = ['user_id', 'specialization', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
