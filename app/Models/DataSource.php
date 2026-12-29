<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DataSource extends Model
{
    protected $table = 'data_sources';

    protected $guarded = ['id'];

    protected $casts = ['config' => 'array', 'is_simulated' => 'boolean', 'is_active' => 'boolean', 'last_run_at' => 'datetime'];

    public function owner() { return $this->belongsTo(User::class, 'owner_user_id'); }

    public function batches() { return $this->hasMany(ImportBatch::class); }
}
