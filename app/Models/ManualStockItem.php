<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ManualStockItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['quantity_milli' => 'integer'];
    }

    public function movements()
    {
        return $this->hasMany(ManualStockMovement::class);
    }
}
