@extends('layouts.admin')
@section('title', 'الحسابات المبسطة')
@section('content')
<livewire:independent.accounts :initial-filters="$filters" />
@endsection

@section('quick-add')<button type="button" data-workspace-create><span class="icon-tile"><i data-lucide="plus" aria-hidden="true"></i></span>تسجيل حركة</button>@endsection
