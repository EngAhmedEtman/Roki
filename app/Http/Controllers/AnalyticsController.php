<?php

namespace App\Http\Controllers;

use App\Models\Analytics;
use App\Models\Design;
use App\Support\StorefrontVisitor;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnalyticsController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'event' => ['required', Rule::in(['page_view', 'design_view', 'order_click', 'pricing_open', 'section_view', 'heartbeat'])],
            'value' => ['nullable', 'string', 'max:100'],
            'source' => ['nullable', Rule::in(['design', 'pricing', 'floating', 'header', 'contact', 'other'])],
        ]);

        $identity = [
            'session_id' => $request->session()->getId(),
            'event' => $data['event'],
            'value' => $data['value'] ?? null,
        ];
        $attributes = [
            'visitor_id' => StorefrontVisitor::identify($request),
            'source' => $data['source'] ?? null,
            'ip_address' => $request->ip(),
        ];

        // Keep every real visit/open/click; deduplicate background presence and card impressions.
        if (in_array($data['event'], ['page_view', 'pricing_open', 'order_click'], true)) {
            Analytics::create($identity + $attributes);
        } else {
            $record = Analytics::firstOrCreate($identity, $attributes);
            if ($data['event'] === 'design_view' && $record->wasRecentlyCreated) {
                Design::whereKey($data['value'] ?? null)->where('is_active', true)->increment('views');
            }
            if (! $record->wasRecentlyCreated) {
                $record->fill($attributes)->touch();
            }
        }

        return response()->noContent();
    }
}
