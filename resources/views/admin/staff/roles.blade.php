@extends('layouts.admin')
@section('content')<x-ui.page-header title="الأدوار والصلاحيات" />
@foreach($roles as $role)<details class="ui-card"><summary>{{ $role->name }}</summary>@if($role->key === 'owner')<p>جميع الصلاحيات متاحة للمالك.</p>@else<form method="post" action="{{ route('admin.roles.update',$role) }}">@csrf @foreach(config('permissions.groups') as $group => $permissions)<fieldset><legend>{{ $group }}</legend><div class="ui-grid">@foreach($permissions as $key => $name)<label><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key,$role->permissions))> {{ $name }}</label>@endforeach</div></fieldset>@endforeach<button class="ui-button">حفظ الصلاحيات</button></form>@endif</details>@endforeach
@endsection
