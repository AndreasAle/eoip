<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MappingTemplate extends Model
{
    protected $table = 'mapping_templates';

    protected $guarded = ['id'];

    protected $casts = ['source_headers' => 'array', 'mapping' => 'array'];

    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
}
