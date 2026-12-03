<?php

namespace App\Repositories;

use App\Models\AnalyticsVisit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AcquisitionReports
{
    public function forPeriod(?CarbonImmutable $start): array
    {
        $events = DB::table('analytics')->whereNotNull('visit_id')->where('created_at', '<=', now())
            ->selectRaw("visit_id, sum(case when event = 'page_view' then 1 else 0 end) as page_views,
                max(case when event = 'pricing_open' then 1 else 0 end) as pricing,
                max(case when event = 'order_click' then 1 else 0 end) as whatsapp,
                sum(case when event = 'design_view' then 1 else 0 end) as design_views")->groupBy('visit_id');
        if ($start) {
            $events->where('created_at', '>=', $start->setTimezone(config('app.timezone', 'UTC')));
        }
        $dimensions = ['device_type', 'operating_system', 'browser', 'acquisition_source', 'medium', 'campaign', 'content'];
        $columns = array_map(fn ($key) => 'v.'.$key, $dimensions);
        $query = DB::table('analytics_visits as v')->joinSub($events, 'e', 'v.id', '=', 'e.visit_id')
            ->where('e.page_views', '>', 0)->where('v.created_at', '<=', now());
        if ($start) {
            $query->where('v.created_at', '>=', $start->setTimezone(config('app.timezone', 'UTC')));
        }
        $rows = $query->select($columns)->selectRaw('count(*) as visits, sum(e.pricing) as pricing, sum(e.whatsapp) as whatsapp,
            sum(case when v.engaged_at is not null then 1 else 0 end) as engaged,
            sum(case when e.design_views >= 3 then 1 else 0 end) as explored,
            sum(case when v.is_new_visitor = 1 then 1 else 0 end) as new_visits')
            ->groupBy($columns)->get();
        $total = ['visits' => 0, 'pricing' => 0, 'whatsapp' => 0, 'engaged' => 0, 'explored' => 0, 'new_visits' => 0];
        $devices = $systems = $browsers = $sources = $campaigns = [];
        $deviceLabels = ['mobile' => 'موبايل', 'desktop' => 'كمبيوتر', 'tablet' => 'تابلت', 'unknown' => 'غير معروف'];
        $sourceLabels = ['direct_unknown' => 'مباشر أو مصدر غير معروف', 'unspecified_utm' => 'رابط UTM بدون مصدر', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'google' => 'Google'];
        $add = function (&$groups, $key, $labels, $row) use ($total) {
            $groups[$key] ??= $labels + $total;
            foreach (array_keys($total) as $field) {
                $groups[$key][$field] += (int) $row->{$field};
            }
        };
        foreach ($rows as $row) {
            foreach (array_keys($total) as $field) {
                $total[$field] += (int) $row->{$field};
            }
            $add($devices, $row->device_type, ['label' => $deviceLabels[$row->device_type] ?? 'غير معروف'], $row);
            $add($systems, $row->operating_system, ['label' => $row->operating_system === 'unknown' ? 'غير معروف' : $row->operating_system], $row);
            $add($browsers, $row->browser, ['label' => $row->browser === 'unknown' ? 'غير معروف' : $row->browser], $row);
            $sourceKey = json_encode([$row->acquisition_source, $row->medium]);
            $add($sources, $sourceKey, ['label' => $sourceLabels[$row->acquisition_source] ?? $row->acquisition_source, 'medium' => $row->medium], $row);
            if ($row->campaign !== null) {
                $campaignKey = json_encode([$row->acquisition_source, $row->medium, $row->campaign, $row->content]);
                $add($campaigns, $campaignKey, ['label' => $row->campaign, 'content' => $row->content, 'source' => $sourceLabels[$row->acquisition_source] ?? $row->acquisition_source, 'medium' => $row->medium], $row);
            }
        }
        $withRates = fn ($group) => $group + [
            'pricingRate' => $group['visits'] ? round($group['pricing'] * 100 / $group['visits'], 1) : 0,
            'whatsappRate' => $group['visits'] ? round($group['whatsapp'] * 100 / $group['visits'], 1) : 0,
            'engagedRate' => $group['visits'] ? round($group['engaged'] * 100 / $group['visits'], 1) : 0,
        ];
        $sorted = fn ($groups) => collect($groups)->map($withRates)->sortByDesc('visits')->values()->all();

        return [
            'totals' => $withRates($total), 'devices' => $sorted($devices), 'systems' => $sorted($systems),
            'browsers' => $sorted($browsers), 'sources' => $sorted($sources), 'campaigns' => $sorted($campaigns),
            'since' => AnalyticsVisit::min('created_at'),
        ];
    }
}
