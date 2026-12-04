<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_on' => 'date', 'quantity' => 'integer', 'unit_cost_cents' => 'integer'];
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function location()
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('حركة مخزون لا تُعدل.'));
        static::deleting(fn () => throw new \LogicException('حركة مخزون لا تُحذف.'));
    }
}
