<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GeneratedReport extends Model
{
    protected $table = 'generated_reports';

    protected $guarded = ['id'];

    protected $casts = ['filters' => 'array'];

    public function user() { return $this->belongsTo(User::class); }

    public function approval() { return $this->morphOne(Approval::class, 'approvable'); }
}
