<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerOrderItem extends Model
{
    /** Item kinds. Cards and stickers are printed per order; products may come from stock. */
    public const KINDS = ['design' => 'كارت', 'sticker' => 'استيكر', 'product' => 'منتج'];

    public const PRINT_KINDS = ['design', 'sticker'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_price_cents' => 'integer', 'unit_cost_cents' => 'integer', 'total_cents' => 'integer'];
    }

    public function isPrinted(): bool
    {
        return in_array($this->kind, self::PRINT_KINDS, true);
    }

    public function getUnitLabelAttribute(): string
    {
        return match ($this->kind) {
            'product' => 'قطعة',
            'sticker' => 'استيكر',
            default => 'كارت',
        };
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function attachments()
    {
        return $this->hasMany(OrderAttachment::class);
    }
}
