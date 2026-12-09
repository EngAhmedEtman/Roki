@props(['active'])
<nav class="iw-nav" aria-label="المتابعة المستقلة">
    @foreach([['accounts','admin.simple-accounts.index','simple_accounts.manage','wallet','الحسابات'],['custody','admin.independent-custody.index','independent_custody.manage','users','العهد'],['stock','admin.manual-stock.index','manual_stock.manage','boxes','الاستوك'],['orders','admin.simple-orders.index','simple_orders.manage','clipboard-list','الأوردرات']] as [$key,$route,$ability,$icon,$label])
        @can($ability)<a href="{{ route($route) }}" wire:navigate @if($active === $key) aria-current="page" @endif><i data-lucide="{{ $icon }}" aria-hidden="true"></i>{{ $label }}</a>@endcan
    @endforeach
</nav>
