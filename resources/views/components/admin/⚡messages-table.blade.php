<?php

use App\Models\ContactMessage;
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

    public function markAsRead($id)
    {
        $message = ContactMessage::find($id);
        if ($message) {
            $message->update(['is_read' => true]);
        }
    }

    public function with()
    {
        $query = ContactMessage::query();

        if (!empty($this->search)) {
            $query->where(function($q) {
                $q->where('name', 'like', '%' . $this->search . '%')
                  ->orWhere('email', 'like', '%' . $this->search . '%')
                  ->orWhere('occasion', 'like', '%' . $this->search . '%');
            });
        }

        if ($this->status !== 'all') {
            $isRead = $this->status === 'read';
            $query->where('is_read', $isRead);
        }

        return [
            'messages' => $query->latest()->paginate(10)
        ];
    }
};
?>

<div class="bg-white rounded-2xl shadow-xl shadow-slate-200/50 border border-slate-100 overflow-hidden transition-all" x-data="{ showFilters: false }">
    <!-- Header & Search -->
    <div class="p-6 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <h2 class="font-bold text-slate-800 text-lg">الرسائل</h2>
        
        <div class="flex items-center gap-3 w-full md:w-auto">
            <div class="relative w-full md:w-72">
                <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                </div>
                <input wire:model.live.debounce.300ms="search" type="text" class="block w-full pr-10 pl-3 py-2 border border-slate-200 rounded-xl text-sm focus:ring-blue-500 focus:border-blue-500 transition-shadow bg-slate-50 focus:bg-white" placeholder="{{ __('messages.search_messages') }}">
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
                    <option value="all">{{ __('messages.all_messages') }}</option>
                    <option value="unread">{{ __('messages.status_new') }}</option>
                    <option value="read">{{ __('messages.status_read') }}</option>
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
                    <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center">الاسم</th>
                    <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center">المناسبة</th>
                    <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center">التاريخ</th>
                    <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center">الحالة</th>
                    <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center w-32">العمليات</th>
                </tr>
            </thead>
            <tbody>
                @forelse($messages as $msg)
                <tr class="hover:bg-slate-50/60 transition-colors {{ !$msg->is_read ? 'bg-amber-50/30' : '' }} group">
                    <td class="px-4 py-2.5 text-[0.8rem] font-bold text-slate-800 border-b border-slate-50 align-middle text-center">{{ $msg->name }}</td>
                    <td class="px-4 py-2.5 text-[0.8rem] font-medium text-slate-600 border-b border-slate-50 align-middle text-center">{{ $msg->occasion ?? '-' }}</td>
                    <td class="px-4 py-2.5 text-[0.8rem] font-medium text-slate-500 border-b border-slate-50 align-middle text-center" dir="ltr">{{ $msg->created_at->format('Y-m-d H:i') }}</td>
                    <td class="px-4 py-2.5 text-[0.8rem] border-b border-slate-50 align-middle text-center">
                        @if($msg->is_read)
                            <span class="inline-flex items-center justify-center bg-emerald-50 text-emerald-600 border border-emerald-100 px-2.5 py-0.5 rounded text-[0.7rem] font-bold">{{ __('messages.status_read') }}</span>
                        @else
                            <span class="inline-flex items-center justify-center bg-rose-50 text-rose-600 border border-rose-100 px-2.5 py-0.5 rounded text-[0.7rem] font-bold">{{ __('messages.status_new') }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-2.5 border-b border-slate-50 align-middle text-center">
                        <div class="flex justify-center items-center gap-2">
                            <a href="{{ route('admin.messages.show', $msg) }}" class="inline-flex items-center justify-center min-h-11 px-3 rounded-lg bg-blue-50 text-blue-700 font-bold" aria-label="فتح رسالة {{ $msg->name }}">عرض</a>
                            <x-admin.delete-modal action="{{ route('admin.messages.destroy', $msg) }}" title="حذف الرسالة" message="هل تريد حذف هذه الرسالة؟" />
                            @if(!$msg->is_read)
                                <button wire:click="markAsRead({{ $msg->id }})" class="p-1 rounded border border-slate-200 bg-white text-slate-400 hover:text-blue-600 hover:border-blue-600 hover:bg-blue-50 shadow-sm transition-all inline-flex items-center justify-center" title="تحديد كمقروءة">
                                    <i data-lucide="check-square" class="w-3.5 h-3.5"></i>
                                </button>
                            @else
                                <span class="p-1 rounded text-slate-300 inline-flex items-center justify-center"><i data-lucide="check" class="w-3.5 h-3.5"></i></span>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="px-4 py-10 text-center text-slate-400 border-b border-slate-50">
                    <i data-lucide="inbox" class="w-10 h-10 mx-auto text-slate-300 mb-2"></i>
                    <span class="text-[0.8rem]">{{ __('messages.no_messages') }}</span>
                </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($messages->hasPages())
    <div class="p-4 border-t border-slate-100">
        {{ $messages->links() }}
    </div>
    @endif
</div>
