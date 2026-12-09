<?php

namespace App\Http\Requests;

use App\Models\IndependentCustodyHolder;
use App\Models\SimpleAccountEntry;
use App\Support\CairoDate;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SimpleAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $custody = in_array($this->input('type'), ['custody_grant', 'custody_return'], true) || ($this->input('type') === 'expense' && is_string($this->input('payment_source')) && str_starts_with($this->input('payment_source'), 'custody:'));

        return $this->user()->can('simple_accounts.manage') && (! $custody || $this->user()->can('independent_custody.manage'));
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('type') === 'expense' && ! $this->has('payment_source')) {
            $this->merge(['payment_source' => 'cash']);
        }
        foreach (['amount', 'opening_cash', 'opening_courier', 'target_balance'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => Money::normalize($this->input($field))]);
            }
        }
    }

    public function rules(): array
    {
        $money = ['required', 'string', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/D'];
        $date = ['required', 'date_format:Y-m-d', 'before_or_equal:'.CairoDate::today()];
        if ($this->routeIs('admin.simple-accounts.open')) {
            return ['opening_cash' => $money, 'opening_courier' => $money, 'started_on' => $date];
        }
        if ($this->routeIs('admin.simple-accounts.adjust-courier')) {
            return [
                'idempotency_key' => ['required', 'uuid'], 'target_balance' => $money,
                'expected_courier' => ['required', 'integer', 'min:0'], 'adjustment_notes' => ['nullable', 'string', 'max:1000'],
                'view_month' => ['nullable', 'regex:/^(?:all|\d{4}-(?:0[1-9]|1[0-2]))$/D'],
            ];
        }

        return [
            'idempotency_key' => ['required', 'uuid'],
            'type' => ['required', Rule::in(array_diff(array_keys(SimpleAccountEntry::TYPES), ['courier_adjustment']))],
            'amount' => [...$money, function ($attribute, $value, $fail) {
                if (is_string($value) && preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $value) && Money::parse($value) === 0) {
                    $fail('المبلغ يجب أن يكون أكبر من صفر.');
                }
            }],
            'category' => ['exclude_unless:type,expense', 'required', Rule::in(array_keys(SimpleAccountEntry::CATEGORIES))],
            'payment_source' => ['exclude_unless:type,expense', 'required', 'string', function ($attribute, $value, $fail) {
                if ($value !== 'cash' && (! preg_match('/^custody:([1-9]\d*)$/D', $value, $match) || ! IndependentCustodyHolder::whereKey($match[1])->exists())) {
                    $fail('اختار الخزنة الرئيسية أو صاحب عهدة صحيح.');
                }
            }],
            'holder_id' => [Rule::excludeIf(! in_array($this->input('type'), ['custody_grant', 'custody_return'], true)), 'required', 'integer', 'exists:independent_custody_holders,id'],
            'occurred_on' => $date,
            'notes' => ['nullable', 'string', 'max:1000'],
            'view_month' => ['nullable', 'regex:/^(?:all|\d{4}-(?:0[1-9]|1[0-2]))$/D'],
        ];
    }

    public function messages(): array
    {
        return [
            '*.regex' => 'اكتب مبلغًا من صفر إلى 12 رقمًا وبحد أقصى منزلتين عشريتين.',
            '*.before_or_equal' => 'التاريخ لا يمكن أن يكون في المستقبل.',
            'category.required' => 'اختار تصنيف المصروف.',
        ];
    }

    public function attributes(): array
    {
        return ['amount' => 'المبلغ', 'opening_cash' => 'الرصيد المتاح عند البداية', 'opening_courier' => 'مستحق الشحن عند البداية', 'started_on' => 'تاريخ البداية', 'occurred_on' => 'تاريخ الحركة', 'notes' => 'التفاصيل', 'category' => 'تصنيف المصروف', 'type' => 'نوع الحركة'];
    }
}
