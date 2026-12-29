<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    protected $table = 'attendances';

    protected $guarded = ['id'];

    protected $casts = ['work_date' => 'date'];

    public function employee() { return $this->belongsTo(Employee::class); }

    public function store() { return $this->belongsTo(Store::class); }
}
