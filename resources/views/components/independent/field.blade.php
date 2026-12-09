@props(['label', 'model', 'type' => 'text', 'required' => false, 'span' => false, 'live' => false])
<div @class(['field', 'span-full' => $span])><label class="field__label" for="iw-{{ str_replace('.', '-', $model) }}">{{ $label }} @if($required)<span class="req" aria-hidden="true">*</span>@endif</label>
    @if($slot->isNotEmpty())<select name="{{ \Illuminate\Support\Str::afterLast($model,'.') }}" id="iw-{{ str_replace('.', '-', $model) }}" @if($live) wire:model.live="{{ $model }}" @else wire:model="{{ $model }}" @endif {{ $attributes }} @required($required)>{{ $slot }}</select>
    @else<input name="{{ \Illuminate\Support\Str::afterLast($model,'.') }}" id="iw-{{ str_replace('.', '-', $model) }}" type="{{ $type }}" @if($live) wire:model.live.debounce.250ms="{{ $model }}" @else wire:model="{{ $model }}" @endif {{ $attributes }} @required($required)>@endif
    @php($fieldError = $errors->first($model) ?: $errors->first(preg_replace('/^(?:form|filterForm)\./', '', $model)))
    @if($fieldError)<span class="field__error">{{ $fieldError }}</span>@endif
</div>
