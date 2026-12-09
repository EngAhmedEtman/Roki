<?php

namespace App\Livewire\Independent;

use App\Models\SimpleOrder;
use App\Services\Orders\SimpleOrderService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

class OrderDetails extends Workspace
{
    #[Locked]
    public int $orderId;

    protected function ability(): string
    {
        return 'simple_orders.view';
    }

    public function mount(int $orderId): void
    {
        SimpleOrder::findOrFail($orderId);
        $this->orderId = $orderId;
    }

    public function changeStatus(string $status, int $version): void
    {
        Gate::authorize('simple_orders.status');
        Validator::make(compact('status', 'version'), ['status' => ['required', Rule::in(array_keys(SimpleOrder::STATUSES))], 'version' => ['required', 'integer', 'min:1']])->validate();
        app(SimpleOrderService::class)->changeStatus(SimpleOrder::findOrFail($this->orderId), $status, $version);
        $this->notice = 'تم تحديث حالة الطلب.';
    }

    public function downloadPdfs(): void
    {
        $this->dispatch('independent-download', url: route('admin.simple-orders.pdfs', SimpleOrder::findOrFail($this->orderId)));
    }

    public function downloadFile(string $id): void
    {
        $order = SimpleOrder::findOrFail($this->orderId);
        $file = $order->attachments()->findOrFail($id);
        $this->dispatch('independent-download', url: route('admin.simple-orders.attachments.download', [$order, $file]));
    }

    public function render()
    {
        return view('livewire.independent.order-details', ['order' => SimpleOrder::with(['items', 'attachments'])->findOrFail($this->orderId)]);
    }
}
