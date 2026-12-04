<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerOrder extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    public const STATUSES = ['new' => 'جديد', 'preparing' => 'جاري التجهيز', 'approval' => 'انتظار موافقة العميل', 'production' => 'قيد التنفيذ', 'ready' => 'جاهز', 'shipped' => 'تم الشحن', 'completed' => 'مكتمل', 'cancelled' => 'ملغي'];

    protected function casts(): array
    {
        return ['delivery_date' => 'date', 'version' => 'integer', 'subtotal_cents' => 'integer', 'discount_cents' => 'integer', 'shipping_cents' => 'integer', 'total_cents' => 'integer', 'paid_cents' => 'integer'];
    }

    public function items()
    {
        return $this->hasMany(CustomerOrderItem::class)->orderBy('position')->orderBy('id');
    }

    public function attachments()
    {
        return $this->hasMany(OrderAttachment::class);
    }

    public function revisions()
    {
        return $this->hasMany(CustomerOrderRevision::class)->orderByDesc('version');
    }

    public function getCodeAttribute(): string
    {
        return 'ROK-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function getBalanceCentsAttribute(): int
    {
        return (int) $this->total_cents - (int) $this->paid_cents;
    }

    public function getItemsSummaryAttribute(): string
    {
        $cards = $this->items->where('kind', 'design')->sum('quantity');
        $products = $this->items->where('kind', 'product')->sum('quantity');
        $parts = [];
        if ($cards) {
            $parts[] = $cards.' كارت';
        }
        if ($products) {
            $parts[] = $products.($cards ? ' قطعة إضافية' : ' قطعة');
        }
        $parts[] = $this->items->count().' بند';

        return implode(' · ', $parts);
    }

    public static function money(int $cents): string
    {
        return Money::number($cents, true).' ج.م.';
    }

    public function getWhatsappUrlAttribute(): string
    {
        $phone = ltrim($this->phone, '+');
        if (str_starts_with($phone, '00')) {
            $phone = substr($phone, 2);
        }
        if (preg_match('/^01\d{9}$/', $phone)) {
            $phone = '2'.$phone;
        }

        return 'https://wa.me/'.$phone;
    }
}
