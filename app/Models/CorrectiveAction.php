<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CorrectiveAction extends Model
{
    protected $table = 'corrective_actions';

    protected $guarded = ['id'];

    protected $casts = [];

    public function user() { return $this->belongsTo(User::class); }
}
