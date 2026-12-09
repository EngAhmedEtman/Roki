@extends('layouts.admin')
@section('title', $order->code)
@section('content')
<livewire:independent.order-details :order-id="$order->id" />
@endsection

@section('quick-add')@can('simple_orders.create')<a href="{{ route('admin.simple-orders.create') }}" wire:navigate><span class="icon-tile"><i data-lucide="plus" aria-hidden="true"></i></span>أوردر جديد</a>@endcan @endsection
