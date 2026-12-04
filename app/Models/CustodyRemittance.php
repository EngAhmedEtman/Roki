<?php

namespace App\Models;

use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Model;

class CustodyRemittance extends Model
{
    protected static function booted(): void
    {
        static::created(fn ($row) => ActivityLogger::log('custody.remitted', $row, ['amount_cents' => $row->amount_cents]));
    }

    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_on' => 'date'];
    }

    public function fromAccount()
    {
        return $this->belongsTo(Account::class, 'from_account_id');
    }

    public function toAccount()
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }
}
