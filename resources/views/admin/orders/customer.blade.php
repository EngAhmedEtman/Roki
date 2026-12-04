@extends('layouts.admin')
@section('content')<x-ui.page-header :title="$customer->name" :description="$customer->phone.' · '.$customer->address" />@foreach($orders as $o)<x-ui.card><a href="{{ route('admin.orders.show',$o) }}">{{ $o->code }} · {{ \App\Models\CustomerOrder::STATUSES[$o->status] }}</a> <x-ui.money :cents="$o->total_cents" /></x-ui.card>@endforeach @endsection
