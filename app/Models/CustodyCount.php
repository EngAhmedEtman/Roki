<?php

namespace App\Models;

use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Model;

class CustodyCount extends Model
{
    protected static function booted(): void
    {
        static::created(fn ($count) => ActivityLogger::log('custody.counted', $count, ['expected' => $count->expected, 'counted' => $count->counted]));
    }

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expected' => 'array', 'counted' => 'array', 'occurred_on' => 'date', 'approved_at' => 'datetime'];
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    public function location()
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id');
    }
}
