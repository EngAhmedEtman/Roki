@extends('layouts.admin')
@section('title', 'الاستوك اليدوي')
@section('content')
<livewire:independent.stock :initial-filters="$filters" />
@endsection

@section('quick-add')<button type="button" data-workspace-create><span class="icon-tile"><i data-lucide="plus" aria-hidden="true"></i></span>صنف جديد</button>@endsection
