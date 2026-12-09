<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IndependentCustodyEntry extends Model
{
    public const TYPES = ['opening' => 'رصيد بداية', 'grant' => 'تسليم عهدة', 'expense' => 'مصروف من العهدة', 'return' => 'إرجاع مبلغ'];

    public const CATEGORIES = ['advertising' => 'إعلانات', 'monthly' => 'مصروفات شهرية', 'execution' => 'تنفيذ أوردرات', 'other' => 'أخرى'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['independent_custody_holder_id' => 'integer', 'amount_cents' => 'integer', 'occurred_on' => 'date', 'voided_at' => 'datetime'];
    }

    public function holder()
    {
        return $this->belongsTo(IndependentCustodyHolder::class, 'independent_custody_holder_id');
    }

    public function accountEntry()
    {
        return $this->hasOne(SimpleAccountEntry::class, 'independent_custody_entry_id');
    }

    public function scopeActive($query)
    {
        return $query->whereNull('voided_at');
    }

    public function effect(): int
    {
        return in_array($this->type, ['opening', 'grant'], true) ? $this->amount_cents : -$this->amount_cents;
    }
}
