<?php

namespace App\Http\Requests;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

class FinanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['amount', 'fee', 'deduction'] as $field) {
            if ($this->has($field)) {
                $value = $this->input($field);
                $this->merge([$field => $value === null || trim((string) $value) === '' ? null : Money::normalize((string) $value)]);
            }
        }
    }

    public function rules(): array
    {
        return ['idempotency_key' => 'required|uuid', 'amount' => ['required', 'regex:/^\d{1,12}(\.\d{1,2})?$/D'], 'fee' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/D'], 'deduction' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/D'], 'occurred_on' => 'required|date_format:Y-m-d', 'period_month' => 'nullable|date_format:Y-m', 'account_id' => 'nullable|exists:accounts,id', 'from_account_id' => 'nullable|exists:accounts,id', 'to_account_id' => 'nullable|exists:accounts,id', 'ledger_category_id' => 'nullable|exists:ledger_categories,id', 'partner_id' => 'nullable|exists:partners,id', 'counter_partner_id' => 'nullable|exists:partners,id', 'employee_id' => 'nullable|exists:employees,id', 'supplier_id' => 'nullable|exists:suppliers,id', 'customer_order_id' => 'nullable|exists:customer_orders,id', 'platform' => 'nullable|string|max:30', 'notes' => 'nullable|string|max:5000', 'receipt' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120', 'type' => 'nullable|string|max:30', 'is_opening' => 'nullable|boolean'];
    }
}
