<?php

namespace App\Http\Requests;

use App\Models\SimpleAccountEntry;
use App\Support\CairoDate;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SimpleAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('simple_accounts.manage');
    }

    protected function prepareForValidation(): void
    {
        foreach (['amount', 'opening_cash', 'opening_courier'] as $field) {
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

        return [
            'idempotency_key' => ['required', 'uuid'],
            'type' => ['required', Rule::in(array_keys(SimpleAccountEntry::TYPES))],
            'amount' => [...$money, function ($attribute, $value, $fail) {
                if (is_string($value) && preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $value) && Money::parse($value) === 0) {
                    $fail('المبلغ يجب أن يكون أكبر من صفر.');
                }
            }],
            'category' => ['exclude_unless:type,expense', 'required', Rule::in(array_keys(SimpleAccountEntry::CATEGORIES))],
            'occurred_on' => $date,
            'notes' => ['nullable', 'string', 'max:1000'],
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
