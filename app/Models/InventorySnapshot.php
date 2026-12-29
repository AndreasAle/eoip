<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventorySnapshot extends Model
{
    protected $table = 'inventory_snapshots';

    protected $guarded = ['id'];

    protected $casts = ['snapshot_date' => 'date'];

    public function store() { return $this->belongsTo(Store::class); }

    public function product() { return $this->belongsTo(Product::class); }
}
