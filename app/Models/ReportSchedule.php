<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportSchedule extends Model
{
    protected $table = 'report_schedules';

    protected $guarded = ['id'];

    protected $casts = ['filters' => 'array', 'is_active' => 'boolean', 'last_run_at' => 'datetime', 'next_run_on' => 'date'];

    public function user() { return $this->belongsTo(User::class); }
}
