<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesDaily extends Model
{
    protected $table = 'sales_daily';

    protected $guarded = ['id'];

    protected $casts = ['sales_date' => 'date', 'sales_amount' => 'float'];

    public function store() { return $this->belongsTo(Store::class); }

    public function category() { return $this->belongsTo(ProductCategory::class, 'category_id'); }
}
