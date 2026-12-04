{{--
    A dialog. With `action` it wraps its content in a POST form that reopens after a validation error.
    Open it with any element that has data-modal-open="{id}". Optional data-action / data-fill / data-title
    on that element set the form action, field values and heading for edit dialogs that share one modal.
--}}
@props([
    'id' => null,
    'title',
    'description' => null,
    'icon' => null,
    'tone' => 'primary',
    'size' => 'md',
    'action' => null,
    'method' => 'post',
    'files' => false,
    'submit' => 'حفظ',
    'submitTone' => 'primary',
    'confirm' => null,
    'openOn' => null,
])
@php
    // Older screens use <x-ui.modal title="..."> without an id: give them an id and their own open button.
    $legacy = $id === null;
    $id ??= 'modal-'.substr(md5($title.uniqid('', true)), 0, 8);
@endphp
@if($legacy)<button type="button" class="btn btn-outline btn-sm" data-modal-open="{{ $id }}">{{ $title }}</button>@endif
<dialog id="{{ $id }}" {{ $attributes->class(['modal', 'modal--'.$size]) }} aria-labelledby="{{ $id }}-title" @if($openOn) data-open-on="{{ $openOn }}" @endif>
    @if($action)
        <form method="post" action="{{ $action }}" @if($files) enctype="multipart/form-data" @endif @if($confirm) data-confirm="{{ $confirm }}" @endif data-default-action="{{ $action }}">
            @csrf
            @if(strtolower($method) !== 'post')@method($method)@endif
            <input type="hidden" name="_modal" value="{{ $id }}">
            <input type="hidden" name="_action" value="{{ $action }}" data-action-field>
    @else
        <div class="modal__inner">
    @endif
        <div class="modal__head">
            @if($icon)<span class="icon-tile tone-{{ $tone }}"><i data-lucide="{{ $icon }}"></i></span>@endif
            <div class="min-w-0">
                <h2 id="{{ $id }}-title" data-modal-title>{{ $title }}</h2>
                @if($description)<p>{{ $description }}</p>@endif
            </div>
            <button type="button" class="modal__close" data-modal-close aria-label="إغلاق"><i data-lucide="x"></i></button>
        </div>
        <div class="modal__body">
            @if($action && $errors->any() && old('_modal') === $id)
                <div class="callout tone-danger mb-4" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
            @endif
            {{ $slot }}
        </div>
        @if($action || isset($footer))
            <div class="modal__foot">
                @isset($footer){{ $footer }}@else
                    <button type="submit" class="btn btn-{{ $submitTone }}" data-submit>{{ $submit }}</button>
                    <button type="button" class="btn btn-ghost" data-modal-close>إلغاء</button>
                @endisset
                @isset($note)<span class="modal__note">{{ $note }}</span>@endisset
            </div>
        @endif
    @if($action)</form>@else</div>@endif
</dialog>
