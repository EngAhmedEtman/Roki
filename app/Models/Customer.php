<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $guarded = [];

    public function orders()
    {
        return $this->hasMany(CustomerOrder::class);
    }

    public static function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[^0-9+]/', '', Money::normalize($phone));
        $phone = preg_replace('/^(?:\+20|0020|20)(1\d{9})$/', '0$1', $phone);

        return $phone;
    }
}
