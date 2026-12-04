<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerOrderItem extends Model
{
    protected $guarded = [];

    public function getUnitLabelAttribute(): string
    {
        return $this->kind === 'product' ? 'قطعة' : 'كارت';
    }

    public function attachments()
    {
        return $this->hasMany(OrderAttachment::class);
    }
}
