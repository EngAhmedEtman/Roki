@props(['cents' => 0, 'signed' => false])
@php $cents = (int) $cents; @endphp
<bdi {{ $attributes->class('money') }}>{{ $signed && $cents > 0 ? '+' : '' }}{{ \App\Support\Money::number($cents, true) }} <small>ج.م</small></bdi>
