<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportBatch extends Model
{
    protected $table = 'import_batches';

    protected $guarded = ['id'];

    protected $casts = ['sheets' => 'array', 'headers' => 'array', 'mapping' => 'array', 'validated_at' => 'datetime', 'committed_at' => 'datetime'];

    public function rows() { return $this->hasMany(ImportRow::class); }

    public function user() { return $this->belongsTo(User::class); }

    public function source() { return $this->belongsTo(DataSource::class, 'data_source_id'); }

    public function template() { return $this->belongsTo(MappingTemplate::class, 'mapping_template_id'); }
}
