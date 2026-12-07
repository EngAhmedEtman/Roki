<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ManualStockMovement extends Model
{
    public const TYPES = ['opening' => 'رصيد بداية', 'in' => 'إضافة', 'out' => 'سحب', 'count' => 'تسوية كمية'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['quantity_milli' => 'integer', 'before_milli' => 'integer', 'after_milli' => 'integer'];
    }

    public function item()
    {
        return $this->belongsTo(ManualStockItem::class, 'manual_stock_item_id');
    }
}
