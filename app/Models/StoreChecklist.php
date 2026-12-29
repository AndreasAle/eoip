<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreChecklist extends Model
{
    protected $table = 'store_checklists';

    protected $guarded = ['id'];

    protected $casts = ['check_date' => 'date'];

    public function store() { return $this->belongsTo(Store::class); }
}
