@php
    $user = auth()->user();
    $unreadMessages = $user->can('site.messages') ? \App\Models\ContactMessage::where('is_read', false)->count() : 0;
@endphp
@foreach(config('navigation', []) as $section => $items)
    @php
        $visible = collect($items)->filter(fn ($item) => Route::has($item[0]) && $user->can($item[1]));
    @endphp
    @if($visible->isNotEmpty())
        <div class="app-nav__group">
            @if($section !== '')<p class="app-nav__heading">{{ $section }}</p>@endif
            @foreach($visible as [$route, $ability, $label, $icon, $pattern])
                @php $active = request()->routeIs(...explode('|', $pattern)); @endphp
                <a href="{{ route($route) }}" @if(str_starts_with($route,'admin.simple-') || in_array($route,['admin.manual-stock.index','admin.independent-custody.index'])) wire:navigate @endif class="app-nav__link" @if($active) aria-current="page" @endif>
                    <i data-lucide="{{ $icon }}" aria-hidden="true"></i>
                    <span>{{ $label }}</span>
                    @if($route === 'admin.messages.index' && $unreadMessages)<span class="app-nav__count" aria-label="{{ $unreadMessages }} رسالة غير مقروءة">{{ $unreadMessages }}</span>@endif
                </a>
            @endforeach
        </div>
    @endif
@endforeach
