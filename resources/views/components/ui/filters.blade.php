@props(['reset' => null])
@php
    $active = collect(request()->query())->except(['page', 'new'])->filter(fn ($v) => $v !== null && $v !== '' && $v !== [])->count();
@endphp
{{-- Always open on desktop (admin.js); collapsed on phones unless a filter is active. --}}
<details class="filters" data-filters @if($active) open @endif>
    <summary class="btn btn-outline filters__toggle"><i data-lucide="sliders-horizontal"></i>الفلاتر @if($active)<span class="filters__count">{{ $active }}</span>@endif</summary>
    <form method="get" {{ $attributes->class('toolbar') }} role="search">
        {{ $slot }}
        <div class="toolbar__actions">
            <button class="btn btn-primary"><i data-lucide="filter"></i>تصفية</button>
            <a class="btn btn-ghost" href="{{ $reset ?? url()->current() }}">مسح</a>
        </div>
    </form>
</details>
