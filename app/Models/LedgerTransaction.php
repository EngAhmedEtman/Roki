<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LedgerTransaction extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_on' => 'date', 'reversed_at' => 'datetime', 'amount_cents' => 'integer', 'is_opening' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(function ($row) {
            if (array_diff(array_keys($row->getDirty()), ['reversed_at', 'updated_at'])) {
                throw new \LogicException('الحركات المالية لا تُعدّل. استخدم العكس.');
            }
        });
        static::deleting(fn () => throw new \LogicException('الحركات المالية لا تُحذف.'));
    }

    public function scopeEffective($q)
    {
        return $q->whereNull('reversal_of_id')->whereNull('reversed_at');
    }

    public function fromAccount()
    {
        return $this->belongsTo(Account::class, 'from_account_id');
    }

    public function toAccount()
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }

    public function category()
    {
        return $this->belongsTo(LedgerCategory::class, 'ledger_category_id');
    }

    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }

    public function counterPartner()
    {
        return $this->belongsTo(Partner::class, 'counter_partner_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
