<?php

namespace App\Livewire;

use App\Models\CustomerOrder;
use App\Services\Orders\CourierSettlementService;
use App\Support\CairoDate;
use App\Support\Money;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Component;

class CourierSettlementForm extends Component
{
    public array $selected = [];

    public string $received = '';

    public string $account = '';

    public string $date = '';

    public string $key = '';

    public bool $confirmSurplus = false;

    public function mount(): void
    {
        Gate::authorize('courier.view');
        $this->date = CairoDate::today();
        $this->key = (string) Str::uuid();
    }

    public function save(CourierSettlementService $service)
    {
        Gate::authorize('courier.settle');
        $this->validate(['selected' => 'required|array|min:1', 'selected.*' => 'integer|distinct|exists:customer_orders,id', 'account' => 'required|exists:accounts,id', 'date' => 'required|date_format:Y-m-d', 'key' => 'required|uuid', 'received' => 'required|string|max:30']);
        $service->settle($this->selected, Money::parse($this->received), (int) $this->account, $this->date, $this->key, $this->confirmSurplus);
        session()->flash('success', 'تم تسجيل تسوية أراميكس.');

        return $this->redirectRoute('admin.courier');
    }

    public function render()
    {
        Gate::authorize('courier.view');
        $orders = CustomerOrder::withTrashed()->where('payment_status', 'with_courier')->withSum(['transactions as receivable' => fn ($q) => $q->effective()->where('type', 'courier_receivable')], 'amount_cents')->orderBy('delivered_on')->get();
        $expected = (int) $orders->whereIn('id', $this->selected)->sum('receivable');
        try {
            $receivedCents = Money::parse($this->received);
        } catch (\Throwable) {
            $receivedCents = 0;
        }

        return view('livewire.courier-settlement-form', compact('orders', 'expected', 'receivedCents'));
    }
}
