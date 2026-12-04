@props(['label' => null, 'name', 'value' => null, 'required' => false, 'hint' => null, 'span' => true, 'rows' => 2])
@php
    $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $id = $attributes->get('id') ?? 'f-'.\Illuminate\Support\Str::slug($key, '-').'-'.substr(md5(uniqid('', true)), 0, 5);
@endphp
<div class="field {{ $span ? 'span-full' : '' }}">
    @if($label)<label class="field__label" for="{{ $id }}">{{ $label }}@if($required)<span class="req" aria-hidden="true">*</span>@endif</label>@endif
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @required($required) @error($key) aria-invalid="true" @enderror {{ $attributes->except('id') }}>{{ old($key, $value) }}</textarea>
    @if($hint)<span class="field__hint">{{ $hint }}</span>@endif
    @error($key)<span class="field__error">{{ $message }}</span>@enderror
</div>
