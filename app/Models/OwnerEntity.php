<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OwnerEntity extends Model
{
    protected $fillable = ['name', 'is_active', 'is_personal', 'sort_order'];

    protected $casts = [
        'is_active' => 'boolean',
        'is_personal' => 'boolean',
        'sort_order' => 'integer',
    ];
}
