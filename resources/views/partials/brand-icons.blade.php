@php
    $brandSettings = $settings ?? \App\Models\Setting::pluck('value', 'key')->toArray();
    $brandVersion = substr(md5($brandSettings['site_logo'] ?? 'designs'), 0, 12);
    $iconUrl = route('brand.image', ['variant' => 'favicon', 'v' => $brandVersion]);
@endphp
<link rel="icon" type="image/png" sizes="180x180" href="{{ $iconUrl }}">
<link rel="apple-touch-icon" href="{{ $iconUrl }}">
