<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrintProjectVersion extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'version' => 'integer'];
    }
}
