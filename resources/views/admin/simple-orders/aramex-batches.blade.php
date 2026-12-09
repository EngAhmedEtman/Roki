@extends('layouts.admin')
@section('title', 'استعلام أراميكس')
@section('content')
<div class="simple-accounts simple-order-page">
    <x-ui.page-header title="استعلام أراميكس" description="أراميكس يقبل حتى 10 أرقام في كل استعلام. افتح المجموعات التالية لمتابعة كل الطلبات."><a class="btn btn-outline" href="{{ route('admin.simple-orders.index') }}">الطلبات</a></x-ui.page-header>
    <x-ui.panel title="مجموعات الشحنات" icon="truck">
        <div class="simple-aramex-batches">@foreach($groups as $codes)<div><strong>المجموعة {{ $loop->iteration }} · {{ count($codes) }} شحنة</strong><p><bdi>{{ implode('، ', $codes) }}</bdi></p><a class="btn btn-primary" href="{{ \App\Support\AramexTracking::url($codes) }}" target="_blank" rel="noopener noreferrer">استعلام أراميكس<i data-lucide="external-link" aria-hidden="true"></i></a></div>@endforeach</div>
    </x-ui.panel>
</div>
@endsection
