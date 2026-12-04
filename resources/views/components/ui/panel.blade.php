@props(['title' => null, 'description' => null, 'icon' => null, 'tone' => 'primary', 'flush' => false])
<section {{ $attributes->class('panel') }}>
    @if($title || isset($actions))
        <div class="panel__head">
            <div class="panel__title">
                @if($icon)<span class="icon-tile tone-{{ $tone }}"><i data-lucide="{{ $icon }}"></i></span>@endif
                <div>
                    @if($title)<h2>{{ $title }}</h2>@endif
                    @if($description)<p>{{ $description }}</p>@endif
                </div>
            </div>
            @isset($actions)<div class="flex flex-wrap gap-2 items-center">{{ $actions }}</div>@endisset
        </div>
    @endif
    @if($flush){{ $slot }}@else<div class="panel__body">{{ $slot }}</div>@endif
    @isset($footer)<div class="panel__foot">{{ $footer }}</div>@endisset
</section>
