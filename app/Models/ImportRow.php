<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportRow extends Model
{
    protected $table = 'import_rows';

    protected $guarded = ['id'];

    protected $casts = ['raw_data' => 'array', 'normalized_data' => 'array', 'errors' => 'array'];

    public function batch() { return $this->belongsTo(ImportBatch::class, 'import_batch_id'); }
}
