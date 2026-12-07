<?php

namespace App\Http\Requests;

use App\Models\ManualStockItem;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ManualStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->routeIs('admin.simple-orders.catalog.store') ? 'simple_orders.manage' : 'manual_stock.manage');
    }

    protected function prepareForValidation(): void
    {
        if ($this->routeIs('admin.simple-orders.catalog.store')) {
            $this->merge(['opening_quantity' => '0']);
        }
        foreach (['quantity', 'opening_quantity'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => Money::normalize($this->input($field))]);
            }
        }
    }

    public function rules(): array
    {
        $quantity = ['required', 'string', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/D'];
        if ($this->routeIs('admin.manual-stock.items.*', 'admin.simple-orders.catalog.store')) {
            $item = $this->route('item');
            $key = $this->input('idempotency_key');
            $existing = $item ?? (is_string($key) && Str::isUuid($key) ? ManualStockItem::where('creation_key', $key)->first() : null);

            return [
                'name' => ['required', 'string', 'max:160', Rule::unique('manual_stock_items', 'name')->ignore($existing?->id)],
                'unit' => ['required', 'string', 'max:30'],
                'idempotency_key' => [$item ? 'nullable' : 'required', 'uuid'],
                'opening_quantity' => $item ? ['exclude'] : $quantity,
                'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:max_width=12000,max_height=12000'],
            ];
        }

        return [
            'item_id' => ['required', 'integer', 'exists:manual_stock_items,id'],
            'idempotency_key' => ['required', 'uuid'], 'type' => ['required', Rule::in(['in', 'out', 'count'])],
            'quantity' => $quantity, 'expected_quantity' => ['required_if:type,count', 'nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'اسم المنتج', 'unit' => 'الوحدة', 'quantity' => 'الكمية', 'opening_quantity' => 'كمية البداية', 'item_id' => 'المنتج', 'notes' => 'التفاصيل'];
    }

    public function messages(): array
    {
        return ['*.regex' => 'اكتب كمية من صفر إلى 9 أرقام وبحد أقصى 3 منازل عشرية.', 'name.unique' => 'في منتج بنفس الاسم في الستوك اليدوي بالفعل.'];
    }
}
