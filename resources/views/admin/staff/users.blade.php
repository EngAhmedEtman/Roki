@extends('layouts.admin')
@section('content')
<x-ui.page-header title="المستخدمون" description="كلمات المرور المؤقتة تُسلّم للمستخدم مباشرة." />
@foreach($users->concat([new \App\Models\User(['is_active' => true])]) as $member)
<details class="ui-card"><summary>{{ $member->exists ? $member->name.' · '.($member->role?->name ?? 'بدون دور') : '+ إضافة مستخدم' }}</summary>
<form class="ui-form" method="post" action="{{ $member->exists ? route('admin.users.update', $member) : route('admin.users.store') }}">@csrf
<label>الاسم<input name="name" value="{{ $member->name }}" required></label><label>البريد<input type="email" name="email" value="{{ $member->email }}" required></label><label>الهاتف<input name="phone" value="{{ $member->phone }}"></label>
<label>الدور<select name="role_id">@foreach($roles as $role)<option value="{{ $role->id }}" @selected($member->role_id === $role->id)>{{ $role->name }}</option>@endforeach</select></label><label>الحالة<select name="is_active"><option value="1" @selected($member->is_active)>نشط</option><option value="0" @selected(!$member->is_active)>موقوف</option></select></label><label>كلمة مرور مؤقتة<input type="password" name="password" minlength="10" autocomplete="new-password" @required(!$member->exists)></label>
@if(\Illuminate\Support\Facades\Schema::hasTable('employees'))<label>ربط بموظف<select name="employee_id"><option value="">بدون</option>@foreach(\App\Models\Employee::all() as $e)<option value="{{ $e->id }}" @selected($e->user_id === $member->id && $member->exists)>{{ $e->name }}</option>@endforeach</select></label><label>ربط بشريك<select name="partner_id"><option value="">بدون</option>@foreach(\App\Models\Partner::all() as $p)<option value="{{ $p->id }}" @selected($p->user_id === $member->id && $member->exists)>{{ $p->name }}</option>@endforeach</select></label>@endif
<button class="ui-button">حفظ</button></form></details>@endforeach
@endsection
