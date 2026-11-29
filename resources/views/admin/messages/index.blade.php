@extends('layouts.admin')

@section('content')
<div class="mb-8">
    <h1 class="text-2xl font-bold text-slate-800">الرسائل</h1>
    <p class="text-slate-500">رسائل العملاء المرسلة من نموذج التواصل</p>
</div>

<livewire:admin.messages-table />
@endsection
