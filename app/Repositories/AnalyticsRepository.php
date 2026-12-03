<?php

namespace App\Repositories;

use App\Models\Analytics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AnalyticsRepository
{
    public function __construct(private readonly AcquisitionReports $acquisitionReports) {}

    public function getActiveUsersCount(int $minutes = 5): int
    {
        return Analytics::where('updated_at', '>=', now()->subMinutes($minutes))
            ->selectRaw('count(distinct coalesce(visitor_id, session_id)) as total')->value('total');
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

    public function getTrafficStats(string $period = '7d'): array
    {
        $today = CarbonImmutable::now('Africa/Cairo')->startOfDay();
        $start = match ($period) {
            'today' => $today,
            '30d' => $today->subDays(29),
            'all' => null,
            default => $today->subDays(6),
        };
        $databaseTimezone = config('app.timezone', 'UTC');
        $query = Analytics::whereIn('event', ['page_view', 'pricing_open', 'order_click'])
            ->where('created_at', '<=', now());
        if ($start) {
            $query->where('created_at', '>=', $start->setTimezone($databaseTimezone));
        }
        $totals = (clone $query)->selectRaw('event, count(*) as total, count(distinct coalesce(visitor_id, session_id)) as visitors')
            ->groupBy('event')->get()->keyBy('event');

        // Bucket by Cairo calendar days using bound UTC boundaries, including DST changes.
        $dailyStart = $start ?? $today->subDays(29);
        $case = 'CASE';
        $bindings = [];
        $daily = [];
        for ($day = $dailyStart; $day->lessThanOrEqualTo($today); $day = $day->addDay()) {
            $date = $day->format('Y-m-d');
            $case .= ' WHEN created_at >= ? AND created_at < ? THEN ?';
            array_push($bindings, $day->setTimezone($databaseTimezone)->format('Y-m-d H:i:s'), $day->addDay()->setTimezone($databaseTimezone)->format('Y-m-d H:i:s'), $date);
            $daily[$date] = ['date' => $date, 'label' => $day->format('d/m'), 'visitors' => 0, 'pricingVisitors' => 0, 'whatsappVisitors' => 0];
        }
        $case .= ' END';
        $rows = (clone $query)->where('created_at', '>=', $dailyStart->setTimezone($databaseTimezone))
            ->selectRaw($case.' as analytics_day, event, count(distinct coalesce(visitor_id, session_id)) as visitors', $bindings)
            ->groupBy('analytics_day', 'event')->get();
        $keys = ['page_view' => 'visitors', 'pricing_open' => 'pricingVisitors', 'order_click' => 'whatsappVisitors'];
        foreach ($rows as $row) {
            if (isset($daily[$row->analytics_day])) {
                $daily[$row->analytics_day][$keys[$row->event]] = (int) $row->visitors;
            }
        }

        $sources = (clone $query)->where('event', 'order_click')
            ->selectRaw("coalesce(source, 'other') as origin, count(*) as total, count(distinct coalesce(visitor_id, session_id)) as visitors")
            ->groupBy('origin')->get()->keyBy('origin');
        $sourceLabels = ['pricing' => 'من حاسبة الأسعار', 'design' => 'من كروت التصميمات', 'floating' => 'زر واتساب العائم', 'header' => 'زر اطلب الآن', 'contact' => 'قسم التواصل', 'other' => 'روابط أخرى وسجلات سابقة'];
        $navigation = (clone $query)->where('event', 'page_view')->selectRaw("coalesce(navigation_type, 'unknown') as kind, count(*) as total")
            ->groupBy('kind')->pluck('total', 'kind');

        return [
            'period' => $period,
            'periodLabel' => ['today' => 'اليوم', '7d' => 'آخر 7 أيام', '30d' => 'آخر 30 يوم', 'all' => 'كل الوقت'][$period],
            'visitors' => (int) ($totals['page_view']->visitors ?? 0),
            'pageViews' => (int) ($totals['page_view']->total ?? 0),
            'pageNavigations' => (int) ($navigation['navigate'] ?? 0),
            'pageReloads' => (int) ($navigation['reload'] ?? 0),
            'pageBackReturns' => (int) ($navigation['back_forward'] ?? 0),
            'pageUnknown' => (int) ($navigation['unknown'] ?? 0),
            'pricingVisitors' => (int) ($totals['pricing_open']->visitors ?? 0),
            'pricingOpens' => (int) ($totals['pricing_open']->total ?? 0),
            'whatsappVisitors' => (int) ($totals['order_click']->visitors ?? 0),
            'whatsappClicks' => (int) ($totals['order_click']->total ?? 0),
            'daily' => array_values($daily),
            'reports' => $this->acquisitionReports->forPeriod($start),
            'sources' => collect($sourceLabels)->map(fn ($label, $key) => [
                'label' => $label, 'clicks' => (int) ($sources[$key]->total ?? 0), 'visitors' => (int) ($sources[$key]->visitors ?? 0),
            ])->values()->all(),
        ];
    }
}
