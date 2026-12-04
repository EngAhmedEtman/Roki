@props(['label' => null, 'name', 'options' => [], 'value' => null, 'placeholder' => null, 'required' => false, 'hint' => null, 'span' => false])
@php
    $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $id = $attributes->get('id') ?? 'f-'.\Illuminate\Support\Str::slug($key, '-').'-'.substr(md5(uniqid('', true)), 0, 5);
    $current = (string) old($key, $value);
@endphp
<div class="field {{ $span ? 'span-full' : '' }}">
    @if($label)<label class="field__label" for="{{ $id }}">{{ $label }}@if($required)<span class="req" aria-hidden="true">*</span>@endif</label>@endif
    <select id="{{ $id }}" name="{{ $name }}" @required($required) @error($key) aria-invalid="true" @enderror {{ $attributes->except('id') }}>
        @if($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @foreach($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected($current !== '' && $current === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
        {{ $slot }}
    </select>
    @if($hint)<span class="field__hint">{{ $hint }}</span>@endif
    @error($key)<span class="field__error">{{ $message }}</span>@enderror
</div>
