<?php

namespace App\Livewire\Independent;

use App\Http\Controllers\SimpleOrderController;
use App\Models\SimpleOrder;
use App\Services\Orders\SimpleOrderService;
use App\Support\AramexTracking;
use App\Support\IndependentForm;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;

class Orders extends Workspace
{
    #[Url]
    public string $q = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $followup = 'all';

    #[Url]
    public string $sort = 'newest';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url(as: 'per_page')]
    public int $perPage = 20;

    #[Url(as: 'view')]
    public string $viewMode = 'rows';

    public array $selected = [];

    protected function ability(): string
    {
        return 'simple_orders.view';
    }

    public function mount(array $initialFilters = []): void
    {
        foreach (['q', 'status', 'followup', 'sort', 'from', 'to'] as $field) {
            if (isset($initialFilters[$field])) {
                $this->$field = (string) $initialFilters[$field];
            }
        }
        $this->perPage = (int) ($initialFilters['per_page'] ?? 20);
        $this->viewMode = $initialFilters['view'] ?? session('simple_orders.view', 'rows');
        $this->filterForm = $this->filters();
    }

    protected function filters(): array
    {
        return ['q' => $this->q, 'status' => $this->status, 'followup' => $this->followup, 'sort' => $this->sort, 'from' => $this->from, 'to' => $this->to, 'per_page' => $this->perPage, 'view' => $this->viewMode];
    }

    protected function data(?array $filters = null): array
    {
        return app(SimpleOrderController::class)->data(IndependentForm::query($filters ?? $this->filters()));
    }

    public function applyFilters(): void
    {
        $filters = $this->data(array_replace($this->filterForm, ['view' => $this->viewMode]))['filters'];
        foreach (['q', 'status', 'followup', 'sort', 'from', 'to'] as $field) {
            $this->$field = (string) ($filters[$field] ?? '');
        }
        $this->perPage = (int) $filters['per_page'];
        $this->selected = [];
        $this->filtersApplied();
    }

    public function clearFilters(): void
    {
        $this->q = $this->status = $this->from = $this->to = '';
        $this->followup = 'all';
        $this->sort = 'newest';
        $this->perPage = 20;
        $this->selected = [];
        $this->filterForm = $this->filters();
        $this->filtersApplied();
    }

    public function setView(string $view): void
    {
        abort_unless(in_array($view, ['rows', 'cards'], true), 422);
        $this->viewMode = $view;
        session()->put('simple_orders.view', $view);
    }

    public function changeStatus(int $id, string $status, int $version): void
    {
        Gate::authorize('simple_orders.status');
        Validator::make(compact('status', 'version'), ['status' => ['required', Rule::in(array_keys(SimpleOrder::STATUSES))], 'version' => ['required', 'integer', 'min:1']])->validate();
        app(SimpleOrderService::class)->changeStatus(SimpleOrder::findOrFail($id), $status, $version);
        $this->notice = 'تم تحديث حالة الطلب.';
        $this->dispatch('independent-order-status-updated', id: $id);
    }

    public function selectAll(bool $checked): void
    {
        $this->selected = $checked ? $this->data()['rows']->getCollection()->filter(fn ($order) => AramexTracking::code($order->aramex_code) !== null)->pluck('id')->map(fn ($id) => (string) $id)->all() : [];
    }

    public function trackingUrl(): ?string
    {
        $this->validate(['selected' => ['required', 'array', 'min:1', 'max:100'], 'selected.*' => ['required', 'integer', 'distinct', 'exists:simple_orders,id']]);
        $orders = SimpleOrder::whereIn('id', $this->selected)->get(['id', 'aramex_code'])->keyBy('id');
        $groups = AramexTracking::groups(array_map(fn ($id) => $orders[$id]->aramex_code, $this->selected));
        if (! $groups) {
            $this->addError('selected', 'الطلبات المحددة ليس بها كود أراميكس صالح.');

            return null;
        }

        return count($groups) === 1 ? AramexTracking::url($groups[0]) : route('admin.simple-orders.aramex', ['orders' => $this->selected]);
    }

    public function downloadPdfs(int $id): void
    {
        $order = SimpleOrder::findOrFail($id);
        abort_unless($order->attachments()->exists(), 404);
        $this->dispatch('independent-download', url: route('admin.simple-orders.pdfs', $order));
    }

    public function render()
    {
        return view('livewire.independent.orders', $this->data());
    }
}
