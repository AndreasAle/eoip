<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperationalAlert extends Model
{
    protected $table = 'operational_alerts';

    protected $guarded = ['id'];

    protected $casts = ['resolved_at' => 'datetime'];

    public function store() { return $this->belongsTo(Store::class); }
}
