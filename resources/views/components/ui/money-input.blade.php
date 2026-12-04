@props(['name', 'value' => '', 'label' => 'المبلغ', 'required' => true, 'hint' => null, 'span' => false])
<x-ui.input :name="$name" :label="$label" :value="$value" :required="$required" :hint="$hint" :span="$span" addon="ج.م" inputmode="decimal" data-money dir="ltr" autocomplete="off" placeholder="0" {{ $attributes }} />
