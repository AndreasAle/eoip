<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditFinding extends Model
{
    protected $table = 'audit_findings';

    protected $guarded = ['id'];

    protected $casts = ['audit_date' => 'date', 'due_date' => 'date', 'resolved_at' => 'date'];

    public function store() { return $this->belongsTo(Store::class); }

    public function actions() { return $this->hasMany(CorrectiveAction::class)->latest(); }

    public function pic() { return $this->belongsTo(User::class, 'pic_user_id'); }
}
