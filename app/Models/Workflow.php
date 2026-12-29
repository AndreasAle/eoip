<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Workflow extends Model
{
    protected $table = 'workflows';

    protected $guarded = ['id'];

    protected $casts = ['conditions' => 'array', 'action_params' => 'array', 'is_enabled' => 'boolean', 'last_run_at' => 'datetime'];

    public function runs() { return $this->hasMany(WorkflowRun::class)->latest(); }
}
