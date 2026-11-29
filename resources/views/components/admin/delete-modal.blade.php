@props([
    'action',
    'title' => 'تأكيد الحذف',
    'message' => 'هل أنت متأكد من رغبتك في الحذف؟ لا يمكن التراجع عن هذه العملية.'
])

<div x-data="{ show: false }" class="inline-block">
    <!-- Trigger Button -->
    <button type="button" @click="show = true" {{ $attributes->merge(['class' => 'p-1 rounded border border-slate-200 bg-white text-slate-400 hover:text-rose-600 hover:border-rose-600 hover:bg-rose-50 shadow-sm transition-all inline-flex items-center justify-center', 'title' => 'حذف']) }}>
        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
    </button>

    <!-- Modal -->
    <div x-show="show" x-trap.inert.noscroll="show" @keydown.escape.window="show = false" style="display: none;" class="fixed inset-0 z-[100] flex items-center justify-center overflow-y-auto" x-id="['delete-title']" :aria-labelledby="$id('delete-title')" role="dialog" aria-modal="true">

        <!-- Backdrop -->
        <div x-show="show"
             x-transition:enter="ease-out duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="ease-in duration-200"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity"
             @click="show = false"></div>

        <!-- Modal Panel -->
        <div x-show="show"
             x-transition:enter="ease-out duration-300"
             x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="ease-in duration-200"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             class="relative bg-white rounded-2xl shadow-2xl w-full max-w-sm p-6 text-center mx-4 overflow-hidden transform transition-all">

            <div class="mx-auto flex items-center justify-center h-14 w-14 rounded-full bg-rose-50 border border-rose-100 mb-5">
                <i data-lucide="alert-triangle" class="h-7 w-7 text-rose-500"></i>
            </div>

            <h3 class="text-lg font-bold text-slate-800 mb-2" :id="$id('delete-title')">{{ $title }}</h3>
            <p class="text-[0.8rem] text-slate-500 mb-6 leading-relaxed">{{ $message }}</p>

            <div class="flex gap-3 w-full">
                <form action="{{ $action }}" method="POST" class="flex-1">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="w-full justify-center rounded-xl border border-transparent bg-rose-500 px-4 py-2.5 text-[0.8rem] font-bold text-white shadow-sm shadow-rose-500/30 hover:bg-rose-600 transition-colors focus:outline-none">
                        نعم، احذف
                    </button>
                </form>
                <button type="button" @click="show = false" class="flex-1 justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-[0.8rem] font-bold text-slate-700 shadow-sm hover:bg-slate-50 hover:text-slate-900 transition-colors focus:outline-none">
                    إلغاء
                </button>
            </div>
        </div>
    </div>
</div>
