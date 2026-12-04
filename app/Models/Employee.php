<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'hired_on' => 'date'];
    }

    public function account()
    {
        return $this->hasOne(Account::class);
    }

    public function stockLocation()
    {
        return $this->hasOne(StockLocation::class);
    }
}
