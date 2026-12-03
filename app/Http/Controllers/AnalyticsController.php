<?php

namespace App\Http\Controllers;

use App\Models\Analytics;
use App\Models\AnalyticsVisit;
use App\Models\Design;
use App\Support\StorefrontVisitor;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnalyticsController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'event' => ['required', Rule::in(['page_view', 'design_view', 'order_click', 'pricing_open', 'section_view', 'heartbeat', 'engagement'])],
            'value' => ['nullable', 'string', 'max:100'],
            'source' => ['nullable', Rule::in(['design', 'pricing', 'floating', 'header', 'contact', 'other'])],
            'visit_id' => ['nullable', 'uuid'],
            'page_id' => ['nullable', 'uuid'],
            'navigation_type' => ['nullable', Rule::in(['navigate', 'reload', 'back_forward', 'unknown'])],
        ]);

        $visitor = StorefrontVisitor::identify($request);
        $visit = isset($data['visit_id']) ? AnalyticsVisit::whereKey($data['visit_id'])->where('visitor_id', $visitor)->first() : null;
        if (isset($data['visit_id']) && ! $visit) {
            abort(422, 'الزيارة غير صالحة.');
        }

        $identity = [
            'session_id' => $request->session()->getId(),
            'event' => $data['event'],
            'value' => $data['value'] ?? null,
            'visit_id' => $visit?->id,
        ];
        $attributes = [
            'visitor_id' => $visitor,
            'source' => $data['source'] ?? null,
            'ip_address' => $request->ip(),
            'page_id' => $data['event'] === 'page_view' ? ($data['page_id'] ?? null) : null,
            'navigation_type' => $data['event'] === 'page_view' ? ($data['navigation_type'] ?? 'unknown') : null,
        ];

        // Keep every real visit/open/click; deduplicate background presence and card impressions.
        if (in_array($data['event'], ['page_view', 'pricing_open', 'order_click'], true)) {
            if ($data['event'] === 'page_view' && $attributes['page_id']) {
                Analytics::firstOrCreate(['visitor_id' => $visitor, 'page_id' => $attributes['page_id'], 'event' => 'page_view'], $identity + $attributes);
            } else {
                Analytics::create($identity + $attributes);
            }
        } else {
            $record = Analytics::firstOrCreate($identity, $attributes);
            if ($data['event'] === 'design_view' && $record->wasRecentlyCreated) {
                Design::whereKey($data['value'] ?? null)->where('is_active', true)->increment('views');
            }
            if (! $record->wasRecentlyCreated) {
                $record->fill($attributes)->touch();
            }
        }

        if ($visit) {
            $visit->update(['last_seen_at' => now()]);
            if (in_array($data['event'], ['engagement', 'pricing_open', 'order_click'], true)) {
                AnalyticsVisit::whereKey($visit->id)->whereNull('engaged_at')->update(['engaged_at' => now()]);
            }
        }

        return response()->noContent();
    }
}
