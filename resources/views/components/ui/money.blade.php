@props(['cents' => 0])<bdi {{ $attributes }}>{{ \App\Support\Money::number((int) $cents, true) }} ج.م.</bdi>
