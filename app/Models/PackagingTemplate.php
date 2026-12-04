<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PackagingTemplate extends Model
{
    protected $guarded = [];

    public function items()
    {
        return $this->hasMany(PackagingTemplateItem::class);
    }
}
