<?php

namespace App\Http\Controllers;

use App\Models\Analytics;
use App\Models\Design;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnalyticsController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'event' => ['required', Rule::in(['page_view', 'design_view', 'order_click', 'section_view', 'heartbeat'])],
            'value' => ['nullable', 'string', 'max:100'],
        ]);

        if ($data['event'] === 'design_view') {
            Design::whereKey($data['value'] ?? null)->where('is_active', true)->increment('views');
        }

        Analytics::updateOrCreate([
            'session_id' => $request->session()->getId(),
            'event' => $data['event'],
            'value' => $data['value'] ?? null,
        ], ['ip_address' => $request->ip(), 'updated_at' => now()]);

        return response()->noContent();
    }
}
