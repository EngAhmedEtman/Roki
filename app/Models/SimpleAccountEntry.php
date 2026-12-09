<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SimpleAccountEntry extends Model
{
    public const TYPES = [
        'income' => 'إيراد',
        'expense' => 'مصروف',
        'courier_due' => 'مستحق شحن',
        'courier_collection' => 'تحصيل شحن',
        'courier_adjustment' => 'تسوية مستحق الشحن',
        'custody_grant' => 'تسليم عهدة',
        'custody_return' => 'إرجاع من العهدة',
    ];

    public const CATEGORIES = [
        'advertising' => 'إعلانات',
        'monthly' => 'مصروفات شهرية',
        'execution' => 'تنفيذ أوردرات',
        'other' => 'أخرى',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'balance_before_cents' => 'integer', 'balance_after_cents' => 'integer', 'independent_custody_entry_id' => 'integer', 'is_legacy_custody' => 'boolean', 'occurred_on' => 'date', 'voided_at' => 'datetime'];
    }

    public function custodyEntry()
    {
        return $this->belongsTo(IndependentCustodyEntry::class, 'independent_custody_entry_id');
    }

    public function getSourceLabelAttribute(): string
    {
        if ($this->independent_custody_entry_id && $this->type !== 'custody_grant') {
            return 'عهدة '.($this->custodyEntry?->holder?->name ?? 'شخص');
        }

        return str_starts_with($this->type, 'courier_') ? 'شركة الشحن' : 'الخزنة الرئيسية';
    }

    public function scopeActive($query)
    {
        return $query->whereNull('voided_at');
    }

    public function cashEffect(): int
    {
        if ($this->is_legacy_custody) {
            return 0;
        }

        return match ($this->type) {
            'income', 'courier_collection', 'custody_return' => $this->amount_cents,
            'expense' => $this->independent_custody_entry_id ? 0 : -$this->amount_cents,
            'custody_grant' => -$this->amount_cents,
            default => 0,
        };
    }

    public function courierEffect(): int
    {
        return match ($this->type) {
            'courier_due' => $this->amount_cents,
            'courier_collection' => -$this->amount_cents,
            'courier_adjustment' => $this->amount_cents,
            default => 0,
        };
    }

    public function custodyEffect(): int
    {
        if (! $this->independent_custody_entry_id) {
            return 0;
        }

        return $this->type === 'custody_grant' ? $this->amount_cents : -$this->amount_cents;
    }
}
