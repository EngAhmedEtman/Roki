<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CourierSettlement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_on' => 'date', 'reversed_at' => 'datetime'];
    }

    public function orders()
    {
        return $this->belongsToMany(CustomerOrder::class, 'courier_settlement_orders')->withTrashed()->withPivot('amount_cents');
    }
}
