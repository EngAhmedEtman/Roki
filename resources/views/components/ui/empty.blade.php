@props(['title' => 'لا توجد بيانات', 'text' => null, 'icon' => 'inbox'])
<div {{ $attributes->class('empty') }}>
    <span class="icon-tile"><i data-lucide="{{ $icon }}"></i></span>
    <h3>{{ $title }}</h3>
    @if($text)<p>{{ $text }}</p>@endif
    {{ $slot }}
</div>
