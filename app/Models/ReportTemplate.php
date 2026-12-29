<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportTemplate extends Model
{
    protected $table = 'report_templates';

    protected $guarded = ['id'];

    protected $casts = ['filters' => 'array'];

}
