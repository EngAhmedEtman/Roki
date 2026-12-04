@props(['label', 'value' => null, 'cents' => null, 'icon' => null, 'tone' => 'primary', 'hint' => null, 'href' => null])
@php $tag = $href ? 'a' : 'article'; @endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->class('metric') }}>
    <div class="min-w-0">
        <p class="metric__label">{{ $label }}</p>
        <p class="metric__value">@if($cents !== null)<x-ui.money :cents="$cents" />@else{{ $value ?? $slot }}@endif</p>
        @if($hint)<p class="metric__hint">{{ $hint }}</p>@endif
    </div>
    @if($icon)<span class="icon-tile tone-{{ $tone }}"><i data-lucide="{{ $icon }}"></i></span>@endif
</{{ $tag }}>
