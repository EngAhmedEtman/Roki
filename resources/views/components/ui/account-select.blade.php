{{--
    Company accounts. Balances are shown only to users allowed to see balances (accounts.view).
    Employees limited to their custody see only their own account, except where customer money is received
    (receive=true): then they also see the company accounts — by name only — to record where a deposit went.
--}}
@props(['name' => 'account_id', 'label' => 'الحساب', 'value' => null, 'required' => false, 'hint' => null, 'span' => false, 'placeholder' => 'اختر الحساب', 'withCourier' => false, 'receive' => false])
@php
    $user = auth()->user();
    $accounts = \App\Models\Account::where('is_active', true)
        ->when(! $withCourier, fn ($q) => $q->where('type', '!=', 'courier'))
        ->orderBy('sort_order')->orderBy('name')->get()
        ->filter(fn ($a) => $user->can('accounts.view') || ($user->employee && $a->employee_id === $user->employee->id) || ($receive && $user->canReceiveInto($a)));
    $showBalances = $user->can('accounts.view');
    $balances = $showBalances ? request()->attributes->get('roki.balances') : [];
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
            <option value="{{ $account->id }}" @if($showBalances) data-balance="{{ $balance }}" @endif data-name="{{ $account->name }}" @selected($current !== '' && $current === (string) $account->id)>{{ $account->name }}@if($showBalances) — {{ \App\Support\Money::number($balance, true) }} ج.م@endif</option>
        @endforeach
    </select>
    @if($hint)<span class="field__hint">{{ $hint }}</span>@endif
    @error($key)<span class="field__error">{{ $message }}</span>@enderror
</div>
