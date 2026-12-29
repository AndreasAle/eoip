<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $table = 'products';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'unit_price' => 'float'];

    public function category() { return $this->belongsTo(ProductCategory::class, 'category_id'); }
}
