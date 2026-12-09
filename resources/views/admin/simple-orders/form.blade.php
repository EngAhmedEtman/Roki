@extends('layouts.admin')
@section('title', $order->exists ? 'تعديل '.$order->code : 'أوردر بسيط جديد')
@section('content')
<livewire:independent.order-editor :order-id="$order->exists ? $order->id : null" />
@endsection

@section('quick-add')<a href="{{ route('admin.simple-orders.create') }}" wire:navigate><span class="icon-tile"><i data-lucide="plus" aria-hidden="true"></i></span>أوردر جديد</a>@endsection
