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
    ];

    public const CATEGORIES = [
        'advertising' => 'إعلانات',
        'monthly' => 'مصروفات شهرية',
        'execution' => 'تنفيذ أوردرات',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'balance_before_cents' => 'integer', 'balance_after_cents' => 'integer', 'occurred_on' => 'date', 'voided_at' => 'datetime'];
    }

    public function scopeActive($query)
    {
        return $query->whereNull('voided_at');
    }

    public function cashEffect(): int
    {
        return match ($this->type) {
            'income', 'courier_collection' => $this->amount_cents,
            'expense' => -$this->amount_cents,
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
}
