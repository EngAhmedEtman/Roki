<?php

namespace App\Http\Requests;

use App\Models\IndependentCustodyEntry;
use App\Models\IndependentCustodyHolder;
use App\Support\CairoDate;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class IndependentCustodyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $holderOnly = $this->routeIs('admin.independent-custody.holders.*') && ($this->route('holder') || (is_string($this->input('opening_amount')) && preg_match('/^0+(?:\.0{1,2})?$/D', $this->input('opening_amount'))));

        return $this->user()->can('independent_custody.manage') && ($holderOnly || $this->user()->can('simple_accounts.manage'));
    }

    protected function prepareForValidation(): void
    {
        foreach (['opening_amount', 'amount'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => Money::normalize($this->input($field))]);
            }
        }
    }

    public function rules(): array
    {
        $money = ['required', 'string', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/D'];
        $date = ['required', 'date_format:Y-m-d', 'before_or_equal:'.CairoDate::today()];
        $context = ['view_month' => ['nullable', 'regex:/^(?:all|\d{4}-(?:0[1-9]|1[0-2]))$/D']];
        if ($this->routeIs('admin.independent-custody.holders.*')) {
            $holder = $this->route('holder');
            $key = $this->input('idempotency_key');
            $existing = $holder ?? (is_string($key) && Str::isUuid($key) ? IndependentCustodyHolder::where('creation_key', $key)->first() : null);

            return $context + [
                'name' => ['required', 'string', 'max:160', Rule::unique('independent_custody_holders', 'name')->ignore($existing?->id)],
                'idempotency_key' => [$holder ? 'nullable' : 'required', 'uuid'],
                'opening_amount' => $holder ? ['exclude'] : $money,
                'opened_on' => $holder ? ['exclude'] : $date,
            ];
        }

        return $context + [
            'holder_id' => ['required', 'integer', 'exists:independent_custody_holders,id'],
            'idempotency_key' => ['required', 'uuid'], 'type' => ['required', Rule::in(['grant', 'expense', 'return'])],
            'amount' => $money, 'occurred_on' => $date,
            'category' => ['exclude_unless:type,expense', 'required', Rule::in(array_keys(IndependentCustodyEntry::CATEGORIES))],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'اسم صاحب العهدة', 'opening_amount' => 'مبلغ البداية', 'opened_on' => 'تاريخ البداية', 'amount' => 'المبلغ', 'holder_id' => 'صاحب العهدة', 'category' => 'التصنيف', 'occurred_on' => 'تاريخ الحركة'];
    }

    public function messages(): array
    {
        return ['name.unique' => 'الاسم مسجل بالفعل في العهد المستقلة.', '*.regex' => 'راجع القيمة المدخلة؛ المبالغ بحد أقصى منزلتين عشريتين.', '*.before_or_equal' => 'لا يمكن تسجيل حركة في المستقبل.'];
    }
}
