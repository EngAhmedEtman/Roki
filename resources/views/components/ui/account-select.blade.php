{{-- Company accounts with their current balance. Employees limited to their custody only see their own account. --}}
@props(['name' => 'account_id', 'label' => 'الحساب', 'value' => null, 'required' => false, 'hint' => null, 'span' => false, 'placeholder' => 'اختر الحساب', 'withCourier' => false])
@php
    $user = auth()->user();
    $accounts = \App\Models\Account::where('is_active', true)
        ->when(! $withCourier, fn ($q) => $q->where('type', '!=', 'courier'))
        ->orderBy('sort_order')->orderBy('name')->get()
        ->filter(fn ($a) => $user->can('accounts.view') || ($user->employee && $a->employee_id === $user->employee->id));
    $balances = request()->attributes->get('roki.balances');
    if ($balances === null) {
        $balances = app(\App\Services\Finance\BalanceService::class)->allBalances();
        request()->attributes->set('roki.balances', $balances);
    }
    $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $current = (string) old($key, $value);
    $id = 'f-'.\Illuminate\Support\Str::slug($key, '-').'-'.substr(md5(uniqid('', true)), 0, 5);
@endphp
<div class="field {{ $span ? 'span-full' : '' }}">
    <label class="field__label" for="{{ $id }}">{{ $label }}@if($required)<span class="req" aria-hidden="true">*</span>@endif</label>
    <select id="{{ $id }}" name="{{ $name }}" data-account @required($required) @error($key) aria-invalid="true" @enderror {{ $attributes }}>
        <option value="">{{ $placeholder }}</option>
        @foreach($accounts as $account)
            @php $balance = (int) ($balances[$account->id] ?? 0); @endphp
            <option value="{{ $account->id }}" data-balance="{{ $balance }}" data-name="{{ $account->name }}" @selected($current !== '' && $current === (string) $account->id)>{{ $account->name }} — {{ \App\Support\Money::number($balance, true) }} ج.م</option>
        @endforeach
    </select>
    @if($hint)<span class="field__hint">{{ $hint }}</span>@endif
    @error($key)<span class="field__error">{{ $message }}</span>@enderror
</div>
