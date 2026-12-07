<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class IndependentCustodyHolder extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['opened_on' => 'date', 'balance_cents' => 'integer'];
    }

    public function entries()
    {
        return $this->hasMany(IndependentCustodyEntry::class);
    }

    public function scopeWithBalance($query)
    {
        return $query->withSum(['entries as balance_cents' => fn ($q) => $q->active()], DB::raw("CASE WHEN type IN ('opening', 'grant') THEN amount_cents ELSE -amount_cents END"));
    }
}
