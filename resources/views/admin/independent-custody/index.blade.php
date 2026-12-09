@extends('layouts.admin')
@section('title', 'عهد الأشخاص')
@section('content')
<livewire:independent.custody :initial-filters="$filters" />
@endsection

@section('quick-add')<button type="button" data-workspace-create><span class="icon-tile"><i data-lucide="plus" aria-hidden="true"></i></span>شخص جديد</button>@endsection
