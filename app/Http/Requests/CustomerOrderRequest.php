<?php

namespace App\Http\Requests;

use App\Models\CustomerOrder;
use App\Models\CustomerOrderItem;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CustomerOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can($this->route('order') ? 'orders.edit' : 'orders.create');
    }

    protected function prepareForValidation(): void
    {
        $values = [];
        foreach (['phone', 'alternate_phone'] as $field) {
            $value = strtr((string) $this->input($field, ''), array_combine(preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY), str_split('01234567890123456789')));
            $values[$field] = preg_replace('/[\s()\-]/u', '', $value) ?: null;
        }
        foreach (['discount', 'shipping', 'paid', 'actual_shipping', 'print_cost'] as $field) {
            if ($this->has($field)) {
                $value = $this->input($field);
                $values[$field] = $value === null || trim((string) $value) === '' ? null : Money::normalize((string) $value);
            }
        }
        if (! $this->user()?->can('orders.edit_costs')) {
            foreach (['actual_shipping', 'shipping_account_id', 'print_cost', 'print_supplier_id'] as $field) {
                $this->request->remove($field);
                unset($values[$field]);
            }
        }
        $items = $this->input('items', []);
        foreach ($items as &$item) {
            if (isset($item['unit_price'])) {
                $item['unit_price'] = Money::normalize((string) $item['unit_price']);
            }
            if (isset($item['quantity'])) {
                $item['quantity'] = Money::normalize((string) $item['quantity']);
            }
            if (! $this->user()?->can('orders.edit_costs')) {
                unset($item['unit_cost']);
            } elseif (isset($item['unit_cost'])) {
                $item['unit_cost'] = trim((string) $item['unit_cost']) === '' ? null : Money::normalize((string) $item['unit_cost']);
            }
        }
        $values['items'] = $items;
        if (is_array($this->input('supplies'))) {
            $supplies = $this->input('supplies');
            foreach ($supplies as &$supply) {
                if (! $this->user()?->can('orders.edit_costs')) {
                    unset($supply['unit_cost']);
                } elseif (array_key_exists('unit_cost', (array) $supply)) {
                    $supply['unit_cost'] = trim((string) $supply['unit_cost']) === '' ? null : Money::normalize((string) $supply['unit_cost']);
                }
            }
            unset($supply);
            $values['supplies'] = $supplies;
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
            'source' => ['nullable', Rule::in(array_keys(CustomerOrder::SOURCES))],
            'delivery_method' => 'nullable|in:aramex,employee,pickup', 'sales_employee_id' => 'nullable|exists:employees,id', 'delivery_employee_id' => 'required_if:delivery_method,employee|nullable|exists:employees,id',
            'courier_account_id' => 'nullable|exists:accounts,id', 'payment_account_id' => 'nullable|exists:accounts,id', 'idempotency_key' => 'required|uuid',
            'actual_shipping' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/D'], 'shipping_account_id' => 'nullable|exists:accounts,id',
            'print_cost' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/D'], 'print_supplier_id' => 'nullable|exists:suppliers,id', 'stock_location_id' => 'nullable|exists:stock_locations,id',
            'supplies' => 'nullable|array|max:40', 'supplies.*.product_id' => 'required|exists:products,id', 'supplies.*.quantity' => 'required|integer|min:1|max:1000000', 'supplies.*.unit_cost' => ['nullable', 'regex:/^\d{1,8}(\.\d{1,2})?$/D'], 'packaging_template_id' => 'nullable|exists:packaging_templates,id',
            'supplies_present' => 'nullable|boolean',
            'items.*.product_id' => 'nullable|exists:products,id',
            'version' => $this->route('order') ? 'required|integer|min:1' : 'nullable|integer',
            'items' => 'required|array|min:1|max:30', 'items.*.id' => ['nullable', 'integer', 'distinct'],
            'items.*.kind' => ['nullable', Rule::in(array_keys(CustomerOrderItem::KINDS))],
            'items.*.unit_cost' => ['nullable', 'regex:/^\d{1,8}(\.\d{1,2})?$/D'],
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
