<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['track_stock' => 'boolean', 'is_active' => 'boolean', 'avg_cost_cents' => 'integer'];
    }

    public function movements()
    {
        return $this->hasMany(StockMovement::class);
    }
}
