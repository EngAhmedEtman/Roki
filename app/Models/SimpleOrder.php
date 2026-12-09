<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SimpleOrder extends Model
{
    public const STATUSES = ['new' => 'جديد', 'at_courier' => 'في شركة الشحن', 'delivered' => 'تم التوصيل', 'collection_requested' => 'تم تقديم طلب تحصيل', 'collected' => 'تم التحصيل'];

    public const LEGACY_STATUSES = ['done' => 'تم (قديم)', 'cancelled' => 'ملغي (قديم)'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['version' => 'integer', 'delivery_date' => 'date', 'subtotal_cents' => 'integer', 'shipping_cents' => 'integer', 'discount_cents' => 'integer', 'extra_cents' => 'integer', 'total_cents' => 'integer', 'deposit_cents' => 'integer'];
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

    public function getRemainingCentsAttribute(): int
    {
        return (int) $this->total_cents - (int) $this->deposit_cents;
    }

    public function getStatusLabelAttribute(): string
    {
        return (self::STATUSES + self::LEGACY_STATUSES)[$this->status] ?? $this->status;
    }
}
