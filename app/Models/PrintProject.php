<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrintProject extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['document' => 'array', 'version' => 'integer'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(PrintProjectVersion::class);
    }

    public function snapshot(): array
    {
        return $this->only(['title', 'client_name', 'client_phone', 'document']);
    }
}
