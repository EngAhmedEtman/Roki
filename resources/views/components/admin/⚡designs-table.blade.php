<?php

use App\Models\Design;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public $search = '';
    public $status = 'all';

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingStatus()
    {
        $this->resetPage();
    }

    public function with()
    {
        $query = Design::with('media');

        if (!empty($this->search)) {
            $query->where(function($q) {
                $q->where('title', 'like', '%' . $this->search . '%')
                  ->orWhere('subtitle', 'like', '%' . $this->search . '%');
            });
        }

        if ($this->status !== 'all') {
            $isActive = $this->status === 'active';
            $query->where('is_active', $isActive);
        }

        return [
            'designs' => $query->ordered()->paginate(10)
        ];
    }
};
?>

<div class="bg-white rounded-2xl shadow-xl shadow-slate-200/50 border border-slate-100 overflow-hidden transition-all" x-data="{ showFilters: false }">
    <!-- Header & Search -->
    <div class="p-6 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <h2 class="font-bold text-slate-800 text-xl">التصميمات</h2>

        <div class="flex items-center gap-3 w-full md:w-auto">
            <div class="relative w-full md:w-72">
                <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                </div>
                <input wire:model.live.debounce.300ms="search" type="text" class="block w-full pr-10 pl-3 py-2 border border-slate-200 rounded-xl text-sm focus:ring-blue-500 focus:border-blue-500 transition-shadow bg-slate-50 focus:bg-white" placeholder="{{ __('messages.search') }}">
            </div>
            <button @click="showFilters = !showFilters" class="px-4 py-2 bg-slate-50 text-slate-600 border border-slate-200 rounded-xl text-sm hover:bg-slate-100 hover:text-blue-600 transition-all flex items-center gap-2 font-medium">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"></path></svg>
                {{ __('messages.advanced_filters') }}
            </button>
        </div>
    </div>

    <!-- Collapsible Advanced Filters -->
    <div x-show="showFilters" x-collapse x-cloak>
        <div class="p-6 bg-slate-50/80 border-b border-slate-100 grid grid-cols-1 md:grid-cols-3 gap-6">
            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-2">{{ __('messages.filter_by_status') }}</label>
                <select wire:model.live="status" class="w-full border-slate-200 rounded-xl text-sm focus:ring-blue-500 focus:border-blue-500 shadow-sm">
                    <option value="all">{{ __('messages.all') }}</option>
                    <option value="active">{{ __('messages.active') }}</option>
                    <option value="inactive">{{ __('messages.inactive') }}</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Data Table -->
    <div class="overflow-x-auto relative rounded-xl border border-slate-100 bg-white">
        <div wire:loading class="absolute inset-0 bg-white/50 backdrop-blur-sm z-10 flex items-center justify-center">
            <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
        </div>
        <table class="w-full text-center border-collapse whitespace-nowrap">
            <thead>
                <tr>
                    <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center w-24">الصورة</th>
                    <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center">العنوان</th>
                    <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center">الحالة</th>
                    <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center">المشاهدات</th>
                    <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center w-32">العمليات</th>
                </tr>
            </thead>
            <tbody>
                @forelse($designs as $design)
                <tr class="hover:bg-slate-50/60 transition-colors group">
                    <td class="px-4 py-2.5 text-[0.8rem] text-slate-700 border-b border-slate-50 align-middle text-center">
                        <div class="flex justify-center">
                            @if($design->media)
                            <img src="{{ asset('storage/' . $design->media->path) }}" class="h-9 w-9 rounded-md object-cover shadow-sm border border-slate-200">
                            @else
                            <div class="h-9 w-9 rounded-md bg-slate-100 flex items-center justify-center text-slate-400 border border-slate-200">
                                <i data-lucide="image" class="w-4 h-4 opacity-50"></i>
                            </div>
                            @endif
                        </div>
                    </td>
                    <td class="px-4 py-2.5 text-[0.8rem] font-bold text-slate-800 border-b border-slate-50 align-middle text-center">{{ $design->title }}</td>
                    <td class="px-4 py-2.5 text-[0.8rem] border-b border-slate-50 align-middle text-center">
                        @if($design->is_active)
                            <span class="inline-flex items-center justify-center bg-emerald-50 text-emerald-600 border border-emerald-100 px-2.5 py-0.5 rounded text-[0.7rem] font-bold">مفعل</span>
                        @else
                            <span class="inline-flex items-center justify-center bg-slate-100 text-slate-500 border border-slate-200 px-2.5 py-0.5 rounded text-[0.7rem] font-bold">غير مفعل</span>
                        @endif
                    </td>
                    <td class="px-4 py-2.5 text-[0.8rem] font-semibold text-slate-500 border-b border-slate-50 align-middle text-center">{{ $design->views }}</td>
                    <td class="px-4 py-2.5 border-b border-slate-50 align-middle text-center">
                        <div class="flex items-center justify-center gap-1.5">
                            <a href="{{ route('admin.print-studio.create', ['design' => $design->id]) }}" class="px-3 py-2 rounded-lg bg-violet-50 text-violet-700 font-bold" title="إنشاء نسخة للطباعة">طباعة</a>
                            <a href="{{ route('admin.designs.edit', $design->id) }}" class="p-1 rounded border border-slate-200 bg-white text-slate-400 hover:text-blue-600 hover:border-blue-600 hover:bg-blue-50 shadow-sm transition-all inline-flex items-center justify-center" title="تعديل">
                                <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                            </a>
                            <x-admin.delete-modal
                                action="{{ route('admin.designs.destroy', $design->id) }}"
                                title="حذف التصميم"
                                message="هل أنت متأكد من رغبتك في حذف هذا التصميم؟ لا يمكن التراجع عن هذه العملية."
                            />
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="px-4 py-10 text-center text-slate-400 border-b border-slate-50">
                    <i data-lucide="folder-open" class="w-10 h-10 mx-auto text-slate-300 mb-2"></i>
                    <span class="text-[0.8rem]">{{ __('messages.no_data') }}</span>
                </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($designs->hasPages())
    <div class="p-4 border-t border-slate-100">
        {{ $designs->links() }}
    </div>
    @endif
</div>
