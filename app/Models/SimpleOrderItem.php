<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SimpleOrderItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_price_cents' => 'integer', 'total_cents' => 'integer'];
    }
}
