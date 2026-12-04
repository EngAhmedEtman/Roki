@props(['label' => null, 'name', 'type' => 'text', 'value' => null, 'required' => false, 'hint' => null, 'span' => false, 'addon' => null])
@php
    $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $id = $attributes->get('id') ?? 'f-'.\Illuminate\Support\Str::slug($key, '-').'-'.substr(md5(uniqid('', true)), 0, 5);
    $current = $type === 'password' || $type === 'file' ? null : old($key, $value);
    $invalid = $errors->has($key);
@endphp
<div class="field {{ $span ? 'span-full' : '' }}">
    @if($label)<label class="field__label" for="{{ $id }}">{{ $label }}@if($required)<span class="req" aria-hidden="true">*</span>@endif</label>@endif
    @if($addon)<div class="input-group">@endif
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" @if($current !== null) value="{{ $current }}" @endif @required($required) @if($invalid) aria-invalid="true" @endif {{ $attributes->except('id') }}>
    @if($addon)<span class="input-group__addon">{{ $addon }}</span></div>@endif
    @if($hint)<span class="field__hint">{{ $hint }}</span>@endif
    @error($key)<span class="field__error">{{ $message }}</span>@enderror
</div>
