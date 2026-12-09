<?php

namespace App\Livewire\Independent;

use App\Http\Requests\ManualStockRequest;
use App\Http\Requests\SimpleOrderRequest;
use App\Models\SimpleOrder;
use App\Services\Inventory\ManualStockService;
use App\Services\Orders\SimpleOrderService;
use App\Support\IndependentForm;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;

class OrderEditor extends Workspace
{
    use WithFileUploads;

    #[Locked]
    public ?int $orderId = null;

    public array $uploads = [];

    protected function ability(): string
    {
        return 'simple_orders.create';
    }

    public function mount(?int $orderId = null): void
    {
        Gate::authorize($orderId ? 'simple_orders.manage' : 'simple_orders.create');
        if ($orderId) {
            SimpleOrder::findOrFail($orderId);
        }
        $this->orderId = $orderId;
    }

    public function saveOrder(array $payload): array
    {
        Gate::authorize($this->orderId ? 'simple_orders.manage' : 'simple_orders.create');
        $order = $this->orderId ? SimpleOrder::findOrFail($this->orderId) : null;
        $files = [];
        foreach ($payload['items'] ?? [] as $index => $item) {
            if (isset($this->uploads['images'][$index])) {
                $files['items'][$index]['image'] = $this->uploads['images'][$index];
            }
        }
        if (! empty($this->uploads['pdfs'])) {
            $files['pdfs'] = $this->uploads['pdfs'];
        }
        try {
            $data = IndependentForm::validate(SimpleOrderRequest::class, $order ? 'admin.simple-orders.update' : 'admin.simple-orders.store', $payload, $order ? ['simpleOrder' => $order] : [], $files);
            $saved = app(SimpleOrderService::class)->save($data, $order);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());

            return ['ok' => false, 'errors' => $exception->errors()];
        }
        $this->resetErrorBag();

        return ['ok' => true, 'url' => route('admin.simple-orders.show', $saved)];
    }

    public function createCatalog(array $payload): array
    {
        Gate::authorize('simple_orders.manage');
        try {
            $data = IndependentForm::validate(ManualStockRequest::class, 'admin.simple-orders.catalog.store', $payload);
            $item = app(ManualStockService::class)->create($data);
        } catch (ValidationException $exception) {
            return ['ok' => false, 'errors' => $exception->errors()];
        }

        return ['ok' => true, 'key' => 'manual:'.$item->id, 'item' => app(SimpleOrderService::class)->catalogItem($item)];
    }

    public function render()
    {
        Gate::authorize($this->orderId ? 'simple_orders.manage' : 'simple_orders.create');
        $order = $this->orderId ? SimpleOrder::with(['items', 'attachments'])->findOrFail($this->orderId) : new SimpleOrder;

        return view('livewire.independent.order-editor', ['order' => $order, 'catalog' => app(SimpleOrderService::class)->catalog()]);
    }
}
