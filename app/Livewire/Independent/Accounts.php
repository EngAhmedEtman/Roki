<?php

namespace App\Livewire\Independent;

use App\Http\Controllers\SimpleAccountController;
use App\Http\Requests\SimpleAccountRequest;
use App\Models\IndependentCustodyHolder;
use App\Models\SimpleAccountBook;
use App\Models\SimpleAccountEntry;
use App\Services\Finance\SimpleAccountService;
use App\Support\CairoDate;
use App\Support\IndependentForm;
use App\Support\Money;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;

class Accounts extends Workspace
{
    #[Url]
    public string $month = '';

    #[Url]
    public string $type = '';

    #[Url]
    public string $category = '';

    #[Url]
    public string $source = '';

    protected function ability(): string
    {
        return 'simple_accounts.manage';
    }

    public function mount(array $initialFilters = []): void
    {
        foreach (['month', 'type', 'category', 'source'] as $field) {
            $this->$field = (string) ($initialFilters[$field] ?? '');
        }
        $this->month = $this->month ?: substr(CairoDate::today(), 0, 7);
        $this->filterForm = $this->filters();
    }

    protected function filters(): array
    {
        return ['month' => $this->month, 'type' => $this->type, 'category' => $this->category, 'source' => $this->source];
    }

    protected function data(?array $filters = null): array
    {
        return app(SimpleAccountController::class)->data(IndependentForm::query($filters ?? $this->filters()), app(SimpleAccountService::class));
    }

    public function applyFilters(): void
    {
        $filters = $this->data($this->filterForm)['filters'];
        foreach (['month', 'type', 'category', 'source'] as $key) {
            $this->$key = (string) ($filters[$key] ?? '');
        }
        $this->filtersApplied();
    }

    public function clearFilters(): void
    {
        $this->month = substr(CairoDate::today(), 0, 7);
        $this->type = $this->category = $this->source = '';
        $this->filterForm = $this->filters();
        $this->filtersApplied();
    }

    public function openMovement(string $type = 'expense'): void
    {
        abort_unless(isset(SimpleAccountEntry::TYPES[$type]) && $type !== 'courier_adjustment', 422);
        if (str_starts_with($type, 'custody_')) {
            Gate::authorize('independent_custody.manage');
        }
        $holders = auth()->user()->can('independent_custody.manage') ? IndependentCustodyHolder::orderBy('name')->get(['id']) : collect();
        $this->opened('movement', ['type' => $type, 'amount' => '', 'category' => 'execution', 'payment_source' => 'cash', 'holder_id' => $holders->count() === 1 ? (string) $holders->first()->id : '', 'occurred_on' => CairoDate::today(), 'notes' => '', 'idempotency_key' => (string) Str::uuid()]);
    }

    public function openOpening(): void
    {
        abort_if(SimpleAccountBook::findOrFail(1)->started_on !== null, 422);
        $this->opened('opening', ['opening_cash' => '0', 'opening_courier' => '0', 'started_on' => CairoDate::today()]);
    }

    public function openAdjustment(): void
    {
        $summary = app(SimpleAccountService::class)->summary(SimpleAccountBook::findOrFail(1));
        $this->opened('adjustment', ['target_balance' => Money::number($summary['courier']), 'expected_courier' => $summary['courier'], 'adjustment_notes' => '', 'idempotency_key' => (string) Str::uuid()]);
    }

    public function save(): void
    {
        $service = app(SimpleAccountService::class);
        if ($this->modal === 'opening') {
            $service->open(IndependentForm::validate(SimpleAccountRequest::class, 'admin.simple-accounts.open', $this->form));
        } elseif ($this->modal === 'adjustment') {
            $service->adjustCourier(IndependentForm::validate(SimpleAccountRequest::class, 'admin.simple-accounts.adjust-courier', $this->form));
        } else {
            abort_unless($this->modal === 'movement', 422);
            $service->record(IndependentForm::validate(SimpleAccountRequest::class, 'admin.simple-accounts.store', $this->form));
        }
        $this->saved('تم حفظ الحركة وتحديث الأرصدة.');
    }

    public function voidEntry(int $id): void
    {
        $entry = SimpleAccountEntry::findOrFail($id);
        if ($entry->independent_custody_entry_id) {
            Gate::authorize('independent_custody.manage');
        }
        app(SimpleAccountService::class)->void($entry);
        $this->notice = 'تم إلغاء الحركة وتصحيح الأرصدة.';
    }

    public function render()
    {
        return view('livewire.independent.accounts', $this->data());
    }
}
