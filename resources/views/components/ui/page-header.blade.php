@props(['title', 'description' => null, 'back' => null, 'crumbs' => []])
<header {{ $attributes->class('page-header') }}>
    <div class="page-header__main">
        @if($back)
            <a class="page-header__back" href="{{ $back }}" aria-label="رجوع" title="رجوع"><i data-lucide="arrow-right"></i></a>
        @endif
        <div class="min-w-0">
            @if($crumbs)
                <nav class="breadcrumbs" aria-label="مسار الصفحة">
                    @foreach($crumbs as $label => $url)
                        @if($url)<a href="{{ $url }}">{{ $label }}</a>@else<span>{{ $label }}</span>@endif
                        @unless($loop->last)<span aria-hidden="true">/</span>@endunless
                    @endforeach
                </nav>
            @endif
            <h1>{{ $title }}</h1>
            @if($description)<p>{{ $description }}</p>@endif
        </div>
    </div>
    @if($slot->isNotEmpty())
        <div class="page-header__actions">{{ $slot }}</div>
    @endif
</header>
