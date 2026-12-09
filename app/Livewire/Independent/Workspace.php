<?php

namespace App\Livewire\Independent;

use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

abstract class Workspace extends Component
{
    use WithPagination;

    #[Locked]
    public string $modal = '';

    #[Locked]
    public ?int $editingId = null;

    public array $form = [];

    public array $filterForm = [];

    #[Locked]
    public string $notice = '';

    abstract protected function ability(): string;

    public function boot(): void
    {
        Gate::authorize($this->ability());
    }

    public function closeModal(): void
    {
        $this->modal = '';
        $this->editingId = null;
        $this->resetValidation();
    }

    protected function opened(string $modal, array $form, ?int $id = null): void
    {
        $this->resetValidation();
        $this->notice = '';
        $this->modal = $modal;
        $this->editingId = $id;
        $this->form = $form;
    }

    protected function saved(string $message): void
    {
        $this->closeModal();
        $this->notice = $message;
    }

    protected function filtersApplied(): void
    {
        $this->resetValidation();
        $this->resetPage();
        $this->dispatch('independent-filters-applied');
    }
}
