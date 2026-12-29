<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    protected $table = 'employees';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'joined_at' => 'date'];

    public function store() { return $this->belongsTo(Store::class); }

    public function department() { return $this->belongsTo(Department::class); }
}
