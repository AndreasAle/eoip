<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesTarget extends Model
{
    protected $table = 'sales_targets';

    protected $guarded = ['id'];

    protected $casts = ['target_amount' => 'float'];

    public function store() { return $this->belongsTo(Store::class); }
}
