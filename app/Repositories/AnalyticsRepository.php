<?php

namespace App\Repositories;

use App\Models\Analytics;
use Illuminate\Support\Facades\DB;

class AnalyticsRepository
{
    public function getActiveUsersCount(int $minutes = 5): int
    {
        return Analytics::where('updated_at', '>=', now()->subMinutes($minutes))
            ->distinct('session_id')
            ->count('session_id');
    }

    public function getTopSections(int $limit = 5)
    {
        return Analytics::where('event', 'section_view')
            ->select('value', DB::raw('count(*) as total'))
            ->groupBy('value')
            ->orderByDesc('total')
            ->take($limit)
            ->get();
    }
}
