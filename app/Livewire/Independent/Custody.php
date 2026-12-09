<?php

namespace App\Livewire\Independent;

use App\Http\Controllers\IndependentCustodyController;
use App\Http\Requests\IndependentCustodyRequest;
use App\Models\IndependentCustodyEntry;
use App\Models\IndependentCustodyHolder;
use App\Services\ActivityLogger;
use App\Services\Finance\IndependentCustodyService;
use App\Support\CairoDate;
use App\Support\IndependentForm;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;

class Custody extends Workspace
{
    #[Url]
    public string $month = '';

    #[Url]
    public string $holder = '';

    #[Url]
    public string $type = '';

    #[Url]
    public string $category = '';

    #[Url]
    public string $tab = 'people';

    protected function ability(): string
    {
        return 'independent_custody.manage';
    }

    public function mount(array $initialFilters = []): void
    {
        foreach (['month', 'holder', 'type', 'category'] as $field) {
            $this->$field = (string) ($initialFilters[$field] ?? '');
        }
        $this->month = $this->month ?: substr(CairoDate::today(), 0, 7);
        $this->filterForm = $this->filters();
    }

    protected function filters(): array
    {
        return ['month' => $this->month, 'holder' => $this->holder, 'type' => $this->type, 'category' => $this->category];
    }

    protected function data(?array $filters = null): array
    {
        return app(IndependentCustodyController::class)->data(IndependentForm::query($filters ?? $this->filters()), app(IndependentCustodyService::class));
    }

    public function applyFilters(): void
    {
        $filters = $this->data($this->filterForm)['filters'];
        foreach (['month', 'holder', 'type', 'category'] as $field) {
            $this->$field = (string) ($filters[$field] ?? '');
        }
        $this->resetPage('holders_page');
        $this->resetPage('entries_page');
        $this->filtersApplied();
    }

    public function clearFilters(): void
    {
        $this->holder = $this->type = $this->category = '';
        $this->month = substr(CairoDate::today(), 0, 7);
        $this->filterForm = $this->filters();
        $this->resetPage('holders_page');
        $this->resetPage('entries_page');
        $this->filtersApplied();
    }

    public function setTab(string $tab): void
    {
        abort_unless(in_array($tab, ['people', 'history']), 422);
        $this->tab = $tab;
    }

    public function openHolder(?int $id = null): void
    {
        $holder = $id ? IndependentCustodyHolder::findOrFail($id) : null;
        $this->opened('holder', ['name' => $holder?->name ?? '', 'opening_amount' => '0', 'opened_on' => CairoDate::today(), 'idempotency_key' => (string) Str::uuid()], $id);
    }

    public function openMovement(string $type = 'expense', ?int $holderId = null): void
    {
        Gate::authorize('simple_accounts.manage');
        abort_unless(in_array($type, ['grant', 'expense', 'return'], true), 422);
        if ($holderId) {
            IndependentCustodyHolder::findOrFail($holderId);
        }
        $choices = IndependentCustodyHolder::orderBy('name')->get(['id']);
        $holderId ??= $this->holder !== '' ? (int) $this->holder : ($choices->count() === 1 ? $choices->first()->id : null);
        $this->opened('movement', ['holder_id' => (string) $holderId, 'type' => $type, 'amount' => '', 'category' => 'execution', 'occurred_on' => CairoDate::today(), 'notes' => '', 'idempotency_key' => (string) Str::uuid()]);
    }

    public function save(): void
    {
        $service = app(IndependentCustodyService::class);
        if ($this->modal === 'holder') {
            $holder = $this->editingId ? IndependentCustodyHolder::findOrFail($this->editingId) : null;
            $data = IndependentForm::validate(IndependentCustodyRequest::class, $holder ? 'admin.independent-custody.holders.update' : 'admin.independent-custody.holders.store', $this->form, $holder ? ['holder' => $holder] : []);
            if ($holder) {
                $holder->update(['name' => $data['name']]);
                ActivityLogger::log('independent_custody.holder_renamed', $holder);
            } else {
                $service->createHolder($data);
            }
        } else {
            abort_unless($this->modal === 'movement', 422);
            Gate::authorize('simple_accounts.manage');
            $service->record(IndependentForm::validate(IndependentCustodyRequest::class, 'admin.independent-custody.store', $this->form));
        }
        $this->saved('تم الحفظ وتحديث العهدة والخزنة.');
    }

    public function voidEntry(int $id): void
    {
        Gate::authorize('simple_accounts.manage');
        app(IndependentCustodyService::class)->void(IndependentCustodyEntry::findOrFail($id));
        $this->notice = 'تم إلغاء الحركة وتصحيح العهدة والخزنة.';
    }

    public function render()
    {
        return view('livewire.independent.custody', $this->data());
    }
}
