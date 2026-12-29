<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Approval extends Model
{
    protected $table = 'approvals';

    protected $guarded = ['id'];

    protected $casts = ['submitted_at' => 'datetime', 'decided_at' => 'datetime'];

    public function approvable() { return $this->morphTo(); }

    public function submitter() { return $this->belongsTo(User::class, 'submitted_by'); }

    public function reviewer() { return $this->belongsTo(User::class, 'reviewer_id'); }

    public function histories() { return $this->hasMany(ApprovalHistory::class)->orderBy('id'); }
}
