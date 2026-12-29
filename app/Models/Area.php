<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Area extends Model
{
    protected $table = 'areas';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function region() { return $this->belongsTo(Region::class); }

    public function stores() { return $this->hasMany(Store::class); }
}
