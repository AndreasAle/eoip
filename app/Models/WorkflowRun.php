<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkflowRun extends Model
{
    protected $table = 'workflow_runs';

    protected $guarded = ['id'];

    protected $casts = ['context' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];

    public function workflow() { return $this->belongsTo(Workflow::class); }
}
