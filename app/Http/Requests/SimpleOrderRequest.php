<?php

namespace App\Http\Requests;

use App\Models\SimpleOrder;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SimpleOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->routeIs('admin.simple-orders.update') ? 'simple_orders.manage' : 'simple_orders.create');
    }

    protected function prepareForValidation(): void
    {
        $values = ['status' => $this->route('simpleOrder')?->status ?? 'new'];
        if ($this->has('deposit')) {
            $deposit = $this->input('deposit');
            $values['deposit'] = $deposit === null || $deposit === '' ? '0' : (is_string($deposit) ? Money::normalize($deposit) : $deposit);
        }
        foreach (['shipping', 'discount', 'extra'] as $key) {
            $value = $this->input($key);
            $values[$key] = $value === null || $value === '' ? '0' : (is_string($value) ? Money::normalize($value) : $value);
        }
        foreach (['phone', 'alternate_phone'] as $key) {
            if (is_string($this->input($key))) {
                $values[$key] = preg_replace('/[\s()\-]/u', '', Money::normalize($this->input($key)));
            }
        }
        $items = $this->input('items');
        if (is_array($items)) {
            foreach ($items as &$item) {
                if (! is_array($item)) {
                    continue;
                }
                foreach (['quantity', 'unit_price'] as $field) {
                    if (isset($item[$field]) && is_string($item[$field])) {
                        $item[$field] = Money::normalize($item[$field]);
                    }
                }
            }
            unset($item);
            $values['items'] = $items;
        }
        $this->merge($values);
    }

    public function rules(): array
    {
        $money = ['required', 'string', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/D'];

        return [
            'customer_name' => ['required', 'string', 'max:200'],
            'phone' => ['required', 'string', 'regex:/^\+?\d{7,20}$/D'], 'alternate_phone' => ['nullable', 'string', 'regex:/^\+?\d{7,20}$/D'],
            'address' => ['nullable', 'string', 'max:3000'], 'delivery_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'], 'status' => ['required', Rule::in(array_keys(SimpleOrder::STATUSES + SimpleOrder::LEGACY_STATUSES))],
            'aramex_code' => ['nullable', 'string', 'max:100'],
            'pdfs' => ['nullable', 'array', 'max:10'],
            'pdfs.*' => ['bail', 'required', 'file', 'mimes:pdf', 'extensions:pdf', 'max:20480', function ($attribute, $file, $fail) {
                if (file_get_contents($file->getRealPath(), false, null, 0, 5) !== '%PDF-') {
                    $fail('الملف لازم يكون PDF صالح.');
                }
            }],
            'remove_attachments' => ['nullable', 'array', 'max:100'],
            'remove_attachments.*' => ['required', 'uuid', 'distinct'],
            'shipping' => $money, 'discount' => $money, 'extra' => $money,
            'deposit' => ['sometimes', ...$money],
            'idempotency_key' => ['required', 'uuid'], 'version' => [$this->route('simpleOrder') ? 'required' : 'nullable', 'integer', 'min:1'],
            'items' => ['required', 'array', 'min:1', 'max:30'], 'items.*' => ['required', 'array'],
            'items.*.id' => ['nullable', 'integer', 'min:1', 'distinct'],
            'items.*.catalog_key' => ['nullable', 'string', 'regex:/^(?:(?:design|product|manual):\d+|custom)$/D'],
            'items.*.title' => ['required', 'string', 'max:255'], 'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_price' => $money,
            'items.*.image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:max_width=12000,max_height=12000'],
            'items.*.remove_image' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['customer_name' => 'اسم العميل', 'phone' => 'الهاتف', 'alternate_phone' => 'الهاتف الآخر', 'address' => 'العنوان', 'delivery_date' => 'موعد التسليم', 'shipping' => 'الشحن', 'discount' => 'الخصم', 'extra' => 'الإضافات', 'deposit' => 'العربون', 'items.*.title' => 'اسم الصنف', 'items.*.quantity' => 'الكمية', 'items.*.unit_price' => 'سعر الوحدة', 'items.*.image' => 'صورة الصنف الخاصة بالطلب'];
    }
}
