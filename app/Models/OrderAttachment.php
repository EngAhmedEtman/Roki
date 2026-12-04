<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class OrderAttachment extends Model
{
    use SoftDeletes;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_public' => 'boolean', 'customer_order_id' => 'integer', 'customer_order_item_id' => 'integer', 'size' => 'integer'];
    }

    public function order()
    {
        return $this->belongsTo(CustomerOrder::class, 'customer_order_id')->withTrashed();
    }

    public function getPublicUrlAttribute(): ?string
    {
        return $this->is_public && ! $this->trashed() ? route('order-files.public', $this) : null;
    }
}
