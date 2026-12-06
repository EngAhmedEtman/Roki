<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SimpleAccountBook extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['opening_cash_cents' => 'integer', 'opening_courier_cents' => 'integer', 'started_on' => 'date'];
    }

    public function entries()
    {
        return $this->hasMany(SimpleAccountEntry::class);
    }
}
