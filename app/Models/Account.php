<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    protected $guarded = [];

    public const TYPES = ['cash' => 'نقدي', 'vodafone_cash' => 'فودافون كاش', 'instapay' => 'إنستاباي', 'bank' => 'بنك', 'courier' => 'شركة شحن', 'custody' => 'عهدة موظف'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'allow_negative' => 'boolean'];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }
}
