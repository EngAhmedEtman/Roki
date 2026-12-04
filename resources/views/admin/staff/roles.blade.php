@extends('layouts.admin')
@section('title', 'الأدوار والصلاحيات')
@section('content')
    <x-ui.page-header title="الأدوار والصلاحيات" description="اختار اللي كل دور يقدر يشوفه ويعمله. المالك عنده كل الصلاحيات دايماً." :back="route('admin.users.index')" />

    <nav class="tabs">
        @foreach($roles as $role)
            <a href="#role-{{ $role->id }}" data-role-tab="{{ $role->id }}" @if($loop->first) aria-current="page" @endif>{{ $role->name }}</a>
        @endforeach
    </nav>

    @foreach($roles as $role)
        <section id="role-{{ $role->id }}" data-role-panel="{{ $role->id }}" @unless($loop->first) hidden @endunless>
            @if($role->key === 'owner')
                <x-ui.panel><div class="callout tone-info">المالك عنده كل الصلاحيات ومينفعش تتعدل.</div></x-ui.panel>
            @else
                <form method="post" action="{{ route('admin.roles.update', $role) }}">
                    @csrf
                    <x-ui.panel :title="'صلاحيات '.$role->name" :description="count($role->permissions ?? []).' صلاحية مفعّلة'" icon="shield-check">
                        <div class="stack" style="gap:12px">
                            @foreach(config('permissions.groups') as $group => $permissions)
                                <fieldset class="perm-group">
                                    <div class="row-between mb-2">
                                        <h3 style="margin:0">{{ $group }}</h3>
                                        <button type="button" class="btn btn-ghost btn-sm" onclick="const boxes=[...this.closest('fieldset').querySelectorAll('input')];const all=boxes.every(b=>b.checked);boxes.forEach(b=>b.checked=!all)">تحديد الكل</button>
                                    </div>
                                    <div class="perm-grid">
                                        @foreach($permissions as $key => $name)
                                            <label class="check"><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key, $role->permissions ?? [], true))> {{ $name }}</label>
                                        @endforeach
                                    </div>
                                </fieldset>
                            @endforeach
                        </div>
                        <x-slot:footer><span></span><button class="btn btn-primary"><i data-lucide="save"></i>حفظ الصلاحيات</button></x-slot:footer>
                    </x-ui.panel>
                </form>
            @endif
        </section>
    @endforeach
    <script>
        document.querySelectorAll('[data-role-tab]').forEach(tab => tab.addEventListener('click', e => {
            e.preventDefault();
            document.querySelectorAll('[data-role-tab]').forEach(t => t.removeAttribute('aria-current'));
            tab.setAttribute('aria-current', 'page');
            document.querySelectorAll('[data-role-panel]').forEach(p => { p.hidden = p.dataset.rolePanel !== tab.dataset.roleTab; });
        }));
    </script>
@endsection
