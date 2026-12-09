@extends('layouts.admin')
@section('title', 'الأوردرات البسيطة')
@section('content')
<livewire:independent.orders :initial-filters="$filters" />
@endsection

@section('quick-add')@can('simple_orders.create')<a href="{{ route('admin.simple-orders.create') }}" wire:navigate><span class="icon-tile"><i data-lucide="plus" aria-hidden="true"></i></span>أوردر جديد</a>@endcan @endsection
