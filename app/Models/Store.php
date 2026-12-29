<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Store extends Model
{
    protected $table = 'stores';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'opened_at' => 'date'];

    public function area() { return $this->belongsTo(Area::class); }

    public function employees() { return $this->hasMany(Employee::class); }
}
