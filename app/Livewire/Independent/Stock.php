<?php

namespace App\Livewire\Independent;

use App\Http\Controllers\ManualStockController;
use App\Http\Requests\ManualStockRequest;
use App\Models\ManualStockItem;
use App\Services\Inventory\ManualStockService;
use App\Support\IndependentForm;
use App\Support\StockQuantity;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;

class Stock extends Workspace
{
    use WithFileUploads;

    #[Url]
    public string $q = '';

    #[Url]
    public string $availability = '';

    #[Url]
    public string $item = '';

    #[Url]
    public string $tab = 'items';

    public $image = null;

    protected function ability(): string
    {
        return 'manual_stock.manage';
    }

    public function mount(array $initialFilters = []): void
    {
        foreach (['q', 'availability', 'item'] as $field) {
            $this->$field = (string) ($initialFilters[$field] ?? '');
        }
        $this->filterForm = $this->filters();
    }

    protected function filters(): array
    {
        return ['q' => $this->q, 'availability' => $this->availability, 'item' => $this->item];
    }

    protected function data(?array $filters = null): array
    {
        return app(ManualStockController::class)->data(IndependentForm::query($filters ?? $this->filters()));
    }

    public function applyFilters(): void
    {
        $filters = $this->data($this->filterForm)['filters'];
        foreach (['q', 'availability', 'item'] as $key) {
            $this->$key = (string) ($filters[$key] ?? '');
        }
        $this->resetPage('items_page');
        $this->resetPage('movements_page');
        $this->filtersApplied();
    }

    public function clearFilters(): void
    {
        $this->q = $this->availability = $this->item = '';
        $this->filterForm = $this->filters();
        $this->resetPage('items_page');
        $this->resetPage('movements_page');
        $this->filtersApplied();
    }

    public function setTab(string $tab): void
    {
        abort_unless(in_array($tab, ['items', 'history']), 422);
        $this->tab = $tab;
    }

    public function openItem(?int $id = null): void
    {
        $item = $id ? ManualStockItem::findOrFail($id) : null;
        $this->image = null;
        $this->opened('item', ['name' => $item?->name ?? '', 'unit' => $item?->unit ?? 'قطعة', 'opening_quantity' => '0', 'idempotency_key' => (string) Str::uuid()], $id);
    }

    public function openMovement(string $type, int $id): void
    {
        abort_unless(in_array($type, ['in', 'out', 'count']), 422);
        $item = ManualStockItem::findOrFail($id);
        $this->opened('movement', ['type' => $type, 'item_id' => $id, 'quantity' => $type === 'count' ? str_replace(',', '', StockQuantity::number($item->quantity_milli)) : '', 'expected_quantity' => $item->quantity_milli, 'notes' => '', 'idempotency_key' => (string) Str::uuid()], $id);
    }

    public function save(): void
    {
        $service = app(ManualStockService::class);
        if ($this->modal === 'item') {
            $item = $this->editingId ? ManualStockItem::findOrFail($this->editingId) : null;
            $data = IndependentForm::validate(ManualStockRequest::class, $item ? 'admin.manual-stock.items.update' : 'admin.manual-stock.items.store', $this->form, $item ? ['item' => $item] : [], $this->image ? ['image' => $this->image] : []);
            if ($item) {
                $service->update($item, $data);
            } else {
                $service->create($data);
            }
        } else {
            abort_unless($this->modal === 'movement', 422);
            $service->move(IndependentForm::validate(ManualStockRequest::class, 'admin.manual-stock.move', $this->form));
        }
        $this->image = null;
        $this->saved('تم الحفظ وتحديث الاستوك.');
    }

    public function render()
    {
        return view('livewire.independent.stock', $this->data());
    }
}
