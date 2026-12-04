<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'hired_on' => 'date', 'commission_value' => 'integer'];
    }

    public const COMMISSION_TYPES = ['none' => 'بدون عمولة', 'fixed' => 'مبلغ ثابت لكل طلب', 'percent' => 'نسبة من قيمة الطلب'];

    public const COMMISSION_SCHEDULES = ['delivery' => 'أول ما الطلب يتسلم', 'biweekly' => 'كل أسبوعين (يوم 1 و16)', 'monthly' => 'كل شهر (أول الشهر)'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function salesOrders()
    {
        return $this->hasMany(CustomerOrder::class, 'sales_employee_id');
    }

    public function commissionLabel(): string
    {
        return match ($this->commission_type) {
            'fixed' => \App\Support\Money::number((int) $this->commission_value).' ج.م لكل طلب',
            'percent' => rtrim(rtrim(number_format($this->commission_value / 100, 2), '0'), '.').'% من قيمة الطلب',
            default => 'بدون عمولة',
        };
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
