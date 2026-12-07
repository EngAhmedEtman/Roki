<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SimpleOrder extends Model
{
    public const STATUSES = ['new' => 'جديد', 'done' => 'تم', 'cancelled' => 'ملغي'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['version' => 'integer', 'delivery_date' => 'date', 'subtotal_cents' => 'integer', 'shipping_cents' => 'integer', 'discount_cents' => 'integer', 'extra_cents' => 'integer', 'total_cents' => 'integer'];
    }

    public function items()
    {
        return $this->hasMany(SimpleOrderItem::class)->orderBy('position');
    }

    public function getCodeAttribute(): string
    {
        return 'SO-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function attachments()
    {
        return $this->hasMany(SimpleOrderAttachment::class)->orderBy('created_at')->orderBy('id');
    }
}
