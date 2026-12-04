@props(['from' => null, 'to' => null])
@php
    $today = \Carbon\CarbonImmutable::now('Africa/Cairo');
    $presets = [
        'اليوم' => [$today, $today],
        'أمس' => [$today->subDay(), $today->subDay()],
        'آخر 7 أيام' => [$today->subDays(6), $today],
        'الشهر الحالي' => [$today->startOfMonth(), $today],
        'الشهر السابق' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
    ];
    $fromValue = request('from', $from ?? \App\Support\CairoDate::today());
    $toValue = request('to', $to ?? \App\Support\CairoDate::today());
@endphp
<div class="field">
    <label class="field__label" for="range-preset">فترة جاهزة</label>
    <select id="range-preset" data-range-presets>
        <option value="">مخصصة</option>
        @foreach($presets as $label => [$start, $end])
            <option data-from="{{ $start->toDateString() }}" data-to="{{ $end->toDateString() }}" @selected($fromValue === $start->toDateString() && $toValue === $end->toDateString())>{{ $label }}</option>
        @endforeach
    </select>
</div>
<div class="field"><label class="field__label" for="range-from">من</label><input id="range-from" type="date" name="from" value="{{ $fromValue }}"></div>
<div class="field"><label class="field__label" for="range-to">إلى</label><input id="range-to" type="date" name="to" value="{{ $toValue }}"></div>
