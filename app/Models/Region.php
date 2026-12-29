<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Region extends Model
{
    protected $table = 'regions';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function areas() { return $this->hasMany(Area::class); }
}
