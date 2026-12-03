<?php

namespace App\Support;

use App\Models\Analytics;
use App\Models\AnalyticsVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class VisitContext
{
    public static function device(string $agent, bool $touch = false): array
    {
        $os = match (true) {
            preg_match('/iPhone|iPad|iPod/i', $agent) === 1, str_contains($agent, 'Macintosh') && $touch => 'iOS',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            preg_match('/Macintosh|Mac OS X/i', $agent) === 1 => 'macOS',
            str_contains($agent, 'CrOS') => 'ChromeOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'unknown',
        };
        $device = match (true) {
            preg_match('/iPad|Tablet|Silk/i', $agent) === 1, $os === 'iOS' && str_contains($agent, 'Macintosh'),
            $os === 'Android' && ! str_contains($agent, 'Mobile') => 'tablet',
            preg_match('/iPhone|iPod|Mobile|Windows Phone/i', $agent) === 1 => 'mobile',
            in_array($os, ['Windows', 'macOS', 'Linux', 'ChromeOS'], true) => 'desktop',
            default => 'unknown',
        };
        $browser = match (true) {
            preg_match('/FBAN|FBAV|FB_IAB/i', $agent) === 1 => 'Facebook app',
            str_contains($agent, 'Instagram') => 'Instagram app',
            preg_match('/TikTok|musical_ly|BytedanceWebview/i', $agent) === 1 => 'TikTok app',
            preg_match('/Edg[AeiOS]*\//i', $agent) === 1 => 'Edge',
            preg_match('/OPR\/|Opera/i', $agent) === 1 => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            preg_match('/Firefox\/|FxiOS\//i', $agent) === 1 => 'Firefox',
            preg_match('/Chrome\/|CriOS\//i', $agent) === 1 => 'Chrome',
            str_contains($agent, 'Safari') => 'Safari',
            default => 'unknown',
        };

        return ['device_type' => $device, 'operating_system' => $os, 'browser' => $browser];
    }

    public static function start(Request $request, string $visitor): AnalyticsVisit
    {
        $data = $request->validate([
            'utm_source' => 'nullable|string|max:120', 'utm_medium' => 'nullable|string|max:120',
            'utm_campaign' => 'nullable|string|max:120', 'utm_content' => 'nullable|string|max:120',
            'referrer_host' => ['nullable', 'string', 'max:253', 'regex:/^[a-z0-9.-]+$/i'],
            'touch' => 'nullable|boolean',
        ]);
        $host = strtolower(trim($data['referrer_host'] ?? ''));
        $host = preg_replace('/^www\./', '', $host);
        $ownHost = preg_replace('/^www\./', '', strtolower($request->getHost()));
        if ($host === $ownHost) {
            $host = '';
        }
        $source = trim($data['utm_source'] ?? '');
        $explicit = $source !== '' || ! empty($data['utm_campaign']);
        $inferred = match (true) {
            self::isDomain($host, 'facebook.com'), self::isDomain($host, 'fb.com') => 'facebook',
            self::isDomain($host, 'instagram.com') => 'instagram',
            self::isDomain($host, 'tiktok.com') => 'tiktok',
            preg_match('/(^|\.)google\.[a-z.]+$/', $host) === 1 => 'google',
            $host !== '' => $host,
            default => 'direct_unknown',
        };
        $attributes = [
            'acquisition_source' => $source !== '' ? strtolower($source) : ($explicit ? 'unspecified_utm' : $inferred),
            'medium' => ($medium = strtolower(trim($data['utm_medium'] ?? ''))) !== '' ? $medium : null,
            'campaign' => ($campaign = trim($data['utm_campaign'] ?? '')) !== '' ? $campaign : null,
            'content' => ($content = trim($data['utm_content'] ?? '')) !== '' ? $content : null,
        ];
        $active = AnalyticsVisit::whereKey($request->session()->get('analytics_visit_id'))
            ->where('visitor_id', $visitor)->where('last_seen_at', '>=', now()->subMinutes(30))->first();
        $sameCampaign = $active && collect($attributes)->every(fn ($value, $key) => $active->{$key} === $value);
        if ($active && ($sameCampaign || (! $explicit && ($host === '' || $host === $active->referrer_host)))) {
            $active->update(['last_seen_at' => now()]);

            return $active;
        }
        $visit = AnalyticsVisit::create($attributes + self::device($request->userAgent() ?? '', (bool) ($data['touch'] ?? false)) + [
            'id' => (string) Str::uuid(), 'visitor_id' => $visitor, 'referrer_host' => $host ?: null,
            'is_new_visitor' => ! AnalyticsVisit::where('visitor_id', $visitor)->exists() && ! Analytics::where('visitor_id', $visitor)->exists(),
            'last_seen_at' => now(),
        ]);
        $request->session()->put('analytics_visit_id', $visit->id);

        return $visit;
    }

    private static function isDomain(string $host, string $domain): bool
    {
        return $host === $domain || str_ends_with($host, '.'.$domain);
    }
}
