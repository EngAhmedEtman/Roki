<?php

namespace App\Http\Requests;

use App\Models\CustomerOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CustomerOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $values = [];
        foreach (['phone', 'alternate_phone'] as $field) {
            $value = strtr((string) $this->input($field, ''), array_combine(preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY), str_split('01234567890123456789')));
            $values[$field] = preg_replace('/[\s()\-]/u', '', $value) ?: null;
        }
        $this->merge($values);
    }

    public function rules(): array
    {
        $money = ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'];

        return [
            'customer_name' => 'required|string|max:200', 'phone' => ['required', 'regex:/^\+?\d{7,20}$/'],
            'alternate_phone' => ['nullable', 'regex:/^\+?\d{7,20}$/'], 'address' => 'required|string|max:3000',
            'aramex_code' => 'nullable|string|max:100', 'status' => ['required', Rule::in(array_keys(CustomerOrder::STATUSES))],
            'delivery_date' => 'nullable|date_format:Y-m-d', 'notes' => 'nullable|string|max:10000',
            'discount' => $money, 'shipping' => $money, 'paid' => $money,
            'version' => $this->route('order') ? 'required|integer|min:1' : 'nullable|integer',
            'items' => 'required|array|min:1|max:30', 'items.*.id' => ['nullable', 'integer', 'distinct'],
            'items.*.kind' => ['nullable', Rule::in(['design', 'product'])],
            'items.*.design_id' => ['nullable', 'integer', Rule::exists('designs', 'id')],
            'items.*.title' => 'required_if:items.*.kind,product|nullable|string|max:255', 'items.*.quantity' => 'required|integer|min:1|max:1000000',
            'items.*.unit_price' => $money, 'items.*.notes' => 'nullable|string|max:5000',
            'items.*.image' => 'nullable|file|image|mimes:jpg,jpeg,png,webp|max:25600',
            'pdfs' => 'nullable|array|max:10', 'pdfs.*' => 'file|mimes:pdf|max:25600',
        ];
    }

    public function attributes(): array
    {
        return ['customer_name' => 'اسم العميل', 'phone' => 'رقم التليفون', 'alternate_phone' => 'رقم التليفون الآخر', 'address' => 'العنوان التفصيلي', 'discount' => 'الخصم', 'shipping' => 'الشحن', 'paid' => 'المدفوع', 'items.*.title' => 'اسم المنتج', 'items.*.quantity' => 'الكمية', 'items.*.unit_price' => 'سعر القطعة', 'items.*.image' => 'الصورة', 'pdfs.*' => 'ملف PDF للطباعة'];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (count(Arr::flatten($this->allFiles())) > 10) {
                $validator->errors()->add('items', 'ارفع حتى 10 ملفات في الحفظة الواحدة، ويمكن إضافة ملفات أخرى بعد الحفظ.');
            }
        }];
    }
}
