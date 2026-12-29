<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApprovalHistory extends Model
{
    protected $table = 'approval_histories';

    protected $guarded = ['id'];

    protected $casts = ['created_at' => 'datetime'];

    public $timestamps = false;

    public function user() { return $this->belongsTo(User::class); }
}
