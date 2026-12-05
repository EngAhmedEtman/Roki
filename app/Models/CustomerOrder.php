<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerOrder extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    public const STATUSES = ['new' => 'جديد', 'preparing' => 'جاري التجهيز', 'approval' => 'انتظار موافقة العميل', 'production' => 'قيد التنفيذ', 'ready' => 'جاهز', 'shipped' => 'تم الشحن', 'delivered' => 'تم التسليم', 'completed' => 'مكتمل', 'cancelled' => 'ملغي'];

    public const SOURCES = ['facebook' => 'فيسبوك', 'instagram' => 'إنستجرام', 'tiktok' => 'تيك توك', 'whatsapp' => 'واتساب', 'website' => 'الموقع', 'referral' => 'ترشيح', 'returning' => 'عميل قديم', 'other' => 'أخرى'];

    public const PAYMENT_STATUSES = ['unpaid' => 'غير مدفوع', 'deposit' => 'عربون', 'with_courier' => 'مع أراميكس', 'paid' => 'مدفوع'];

    protected function casts(): array
    {
        return ['delivery_date' => 'date', 'delivered_on' => 'date', 'collected_at' => 'datetime', 'cancelled_at' => 'datetime', 'stock_deducted_at' => 'datetime', 'version' => 'integer', 'subtotal_cents' => 'integer', 'discount_cents' => 'integer', 'shipping_cents' => 'integer', 'total_cents' => 'integer', 'paid_cents' => 'integer', 'commission_cents' => 'integer'];
    }

    public function salesEmployee()
    {
        return $this->belongsTo(Employee::class, 'sales_employee_id');
    }

    /** Orders an employee works on: the ones they took (sales) or deliver themselves. */
    public function courierCostAccount()
    {
        return $this->belongsTo(Account::class, 'courier_cost_account_id');
    }

    /** Orders with a line whose cost was never typed: their profit is overstated until it is. */
    public function scopeMissingItemCost($query)
    {
        return $query->whereNull('cancelled_at')->whereHas('items', fn ($q) => $q->whereNull('unit_cost_cents'));
    }

    /** Aramex orders that left the shop while what Aramex charged us for them is still unrecorded. */
    public function scopeMissingCourierCost($query)
    {
        return $query->where('delivery_method', 'aramex')->whereNull('cancelled_at')
            ->where(fn ($q) => $q->whereIn('status', ['shipped', 'delivered', 'completed'])->orWhereNotNull('delivered_on'))
            ->whereDoesntHave('transactions', fn ($q) => $q->effective()->where('type', 'expense')->whereHas('category', fn ($c) => $c->where('key', 'shipping')));
    }

    public function scopeForEmployee($query, ?int $employee)
    {
        return $query->where(fn ($q) => $q->where('sales_employee_id', $employee ?? 0)->orWhere('delivery_employee_id', $employee ?? 0));
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function transactions()
    {
        return $this->hasMany(LedgerTransaction::class);
    }

    public function supplies()
    {
        return $this->hasMany(OrderSupply::class);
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
        $stickers = $this->items->where('kind', 'sticker')->sum('quantity');
        $products = $this->items->where('kind', 'product')->sum('quantity');
        $parts = [];
        if ($cards) {
            $parts[] = $cards.' كارت';
        }
        if ($stickers) {
            $parts[] = $stickers.' استيكر';
        }
        if ($products) {
            $parts[] = $products.($cards || $stickers ? ' قطعة إضافية' : ' قطعة');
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
