<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['track_stock' => 'boolean', 'is_active' => 'boolean', 'cost_cents' => 'integer', 'sale_price_cents' => 'integer', 'min_qty' => 'integer'];
    }

    public function category()
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    public function movements()
    {
        return $this->hasMany(StockMovement::class);
    }

    /** Stocked products are kept on hand; the others are bought when an order needs them. */
    public function getStockLabelAttribute(): string
    {
        return $this->track_stock ? 'مخزني' : 'يُشترى عند الطلب';
    }
}
