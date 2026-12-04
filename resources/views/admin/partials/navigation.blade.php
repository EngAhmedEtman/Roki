@php($sections = config('navigation', []))
@foreach($sections as $section => $items)
@if(collect($items)->contains(fn($item) => auth()->user()->can($item[1]) && Route::has($item[0])))<h2>{{ $section }}</h2>@endif
@foreach($items as [$route,$ability,$label,$icon])@if(Route::has($route))@can($ability)<a href="{{ route($route) }}" @if(request()->routeIs($route))aria-current="page"@endif><i data-lucide="{{ $icon }}" class="w-5 h-5" aria-hidden="true"></i>{{ $label }}</a>@endcan @endif @endforeach @endforeach
