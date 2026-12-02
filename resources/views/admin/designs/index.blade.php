@extends('layouts.admin')

@section('breadcrumbs')
    <a href="{{ route('admin.dashboard') }}" class="text-slate-400 hover:text-blue-600 transition-colors">الرئيسية</a>
    <i data-lucide="chevron-left" class="w-4 h-4 text-slate-300"></i>
    <span class="text-slate-800">التصميمات</span>
@endsection

@section('content')
<div x-data="{ isDrawerOpen: {{ $errors->any() ? 'true' : 'false' }} }">
    <div class="flex flex-wrap justify-between items-center gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">التصميمات</h1>
            <p class="text-slate-500 text-sm">إدارة تصاميم بطاقات المناسبات</p>
        </div>
        <button @click="isDrawerOpen = true" class="px-5 py-2.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl text-sm hover:from-blue-700 hover:to-indigo-700 shadow-md shadow-blue-500/30 transition-all font-bold flex items-center gap-2">
            <i data-lucide="plus" class="w-4 h-4"></i> إضافة تصميم
        </button>
    </div>

    <a href="{{ route('admin.designs.order') }}" class="inline-flex items-center gap-2 bg-white border border-indigo-200 text-indigo-700 rounded-xl px-4 py-3 mb-5 font-bold text-sm hover:bg-indigo-50">
        <i data-lucide="grip-vertical" class="w-5 h-5"></i> ترتيب الظهور بالسحب والإفلات
    </a>

    <livewire:admin.designs-table />

    <!-- Drawer Overlay -->
    <div x-show="isDrawerOpen"
         x-transition.opacity.duration.300ms
         class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40"
         @click="isDrawerOpen = false" style="display: none;"></div>

    <!-- Drawer Content -->
    <div x-show="isDrawerOpen"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="-translate-x-full"
         x-transition:enter-end="translate-x-0"
         x-transition:leave="transition ease-in duration-300"
         x-transition:leave-start="translate-x-0"
         x-transition:leave-end="-translate-x-full"
         class="fixed inset-y-0 left-0 w-full lg:w-[75%] bg-white shadow-2xl z-50 overflow-y-auto flex flex-col"
         style="display: none;"
         @keydown.escape.window="isDrawerOpen = false">

        <!-- Drawer Header -->
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between sticky top-0 bg-white/95 backdrop-blur-sm z-10">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-blue-50 text-blue-600 rounded-xl flex items-center justify-center">
                    <i data-lucide="plus" class="w-5 h-5"></i>
                </div>
                <div>
                    <h2 class="text-lg font-bold text-slate-800">إضافة تصميم جديد</h2>
                    <p class="text-[11px] text-slate-500">أضف بيانات التصميم للظهور بالصفحة الرئيسية</p>
                </div>
            </div>
            <button @click="isDrawerOpen = false" type="button" class="p-2 text-slate-400 hover:text-rose-500 hover:bg-rose-50 rounded-lg transition-colors">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <!-- Drawer Body -->
        <div class="p-6 flex-1 bg-slate-50/30">
            <form id="design-form" action="{{ route('admin.designs.store') }}" method="POST" enctype="multipart/form-data" class="flex flex-col h-full max-w-6xl mx-auto">
                @csrf

                <div class="flex-1">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        {{-- Title --}}
                        <div class="col-span-1">
                            <label class="block text-[0.75rem] font-bold text-slate-700 mb-1">
                                عنوان التصميم <span class="text-rose-500">*</span>
                            </label>
                            <input type="text" name="title" value="{{ old('title') }}"
                                class="w-full border rounded-lg px-3 py-2 text-[0.8rem] focus:outline-none focus:ring-2 focus:ring-blue-500/50 focus:border-blue-500 transition-all shadow-sm bg-white {{ $errors->has('title') ? 'border-rose-400 bg-rose-50 focus:ring-rose-500/50' : 'border-slate-200' }}"
                                placeholder="مثال: دعوة زفاف">
                            @error('title')
                                <p class="mt-1 text-rose-500 text-[0.65rem] font-bold flex items-center gap-1"><i data-lucide="alert-circle" class="w-3 h-3"></i> {{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Subtitle --}}
                        <div class="col-span-1">
                            <label class="block text-[0.75rem] font-bold text-slate-700 mb-1">وصف قصير</label>
                            <input type="text" name="subtitle" value="{{ old('subtitle') }}"
                                class="w-full border rounded-lg px-3 py-2 text-[0.8rem] focus:outline-none focus:ring-2 focus:ring-blue-500/50 focus:border-blue-500 transition-all shadow-sm bg-white {{ $errors->has('subtitle') ? 'border-rose-400 bg-rose-50 focus:ring-rose-500/50' : 'border-slate-200' }}"
                                placeholder="مثال: تصميم كلاسيكي راقي">
                            @error('subtitle')
                                <p class="mt-1 text-rose-500 text-[0.65rem] font-bold flex items-center gap-1"><i data-lucide="alert-circle" class="w-3 h-3"></i> {{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Link --}}
                        <div class="col-span-1">
                            <label class="block text-[0.75rem] font-bold text-slate-700 mb-1">رابط خارجي (اختياري)</label>
                            <input type="url" name="link" value="{{ old('link') }}" dir="ltr"
                                class="w-full border rounded-lg px-3 py-2 text-[0.8rem] focus:outline-none focus:ring-2 focus:ring-blue-500/50 focus:border-blue-500 transition-all shadow-sm bg-white border-slate-200"
                                placeholder="https://">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-4">
                        {{-- Image Upload --}}
                        <div class="col-span-1">
                            <label class="block text-[0.75rem] font-bold text-slate-700 mb-1">صورة التصميم <span class="text-rose-500">*</span></label>
                            <div id="drop-zone"
                                class="relative border-2 border-dashed rounded-lg p-3 text-center cursor-pointer transition-all duration-300 flex flex-col justify-center items-center h-[100px] bg-white {{ $errors->has('image') ? 'border-rose-400 bg-rose-50' : 'border-slate-200 hover:border-blue-500 hover:bg-blue-50/50' }}">
                                <input type="file" id="image-input" name="image" accept="image/*" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10">

                                <div id="drop-placeholder">
                                    <div class="w-7 h-7 bg-slate-50 rounded-full flex items-center justify-center mx-auto mb-1.5 border border-slate-100">
                                        <i data-lucide="image-plus" class="w-3.5 h-3.5 text-blue-500"></i>
                                    </div>
                                    <p class="text-[0.65rem] font-bold text-slate-700 mb-0.5">اسحب الصورة للرفع</p>
                                    <p class="text-[0.55rem] text-slate-400">JPG, PNG, WEBP (Max 5MB)</p>
                                </div>
                                <div id="image-preview" class="hidden relative z-20 w-full h-full flex items-center justify-center gap-2">
                                    <img id="preview-img" src="" alt="معاينة" class="h-16 rounded shadow-sm border border-slate-200 object-cover">
                                    <div class="text-right flex flex-col items-start">
                                        <button type="button" onclick="clearImage()" class="text-[0.6rem] text-rose-500 hover:text-rose-700 font-bold flex items-center gap-1 bg-rose-50 px-2 py-1 rounded transition-colors border border-rose-100">
                                            <i data-lucide="trash-2" class="w-2.5 h-2.5"></i> إزالة
                                        </button>
                                    </div>
                                </div>
                            </div>
                            @error('image')
                                <p class="mt-1 text-rose-500 text-[0.65rem] font-bold flex items-center gap-1"><i data-lucide="alert-circle" class="w-3 h-3"></i> {{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Admin Notes --}}
                        <div class="col-span-1 flex flex-col">
                            <label class="block text-[0.75rem] font-bold text-amber-800 mb-1 flex items-center gap-1.5">
                                <i data-lucide="lock" class="w-3 h-3"></i> ملاحظات الإدارة
                            </label>
                            <div class="bg-amber-50/30 border border-amber-200/40 rounded-lg p-2 relative overflow-hidden flex-1 flex flex-col">
                                <div class="absolute top-0 right-0 w-1 h-full bg-amber-400"></div>
                                <textarea name="notes" class="flex-1 w-full border rounded-md px-2 py-1.5 focus:outline-none focus:ring-2 focus:ring-amber-500/50 focus:border-amber-500 transition-all shadow-sm bg-white border-amber-200/50 resize-none text-[0.75rem] h-[60px]" placeholder="ملاحظة خاصة (اختياري)">{{ old('notes') }}</textarea>
                            </div>
                        </div>

                        {{-- is_active --}}
                        <div class="col-span-1 flex flex-col">
                            <label class="block text-[0.75rem] font-bold text-slate-700 mb-1">حالة التصميم</label>
                            <div class="bg-white border border-slate-200 rounded-lg p-3 flex items-center justify-between h-[100px] hover:border-blue-300 transition-colors">
                                <div class="flex flex-col">
                                    <span class="text-[0.75rem] font-bold text-slate-800">تفعيل التصميم</span>
                                    <span class="text-[0.6rem] text-slate-500 mt-0.5">سيظهر التصميم فوراً للعملاء</span>
                                </div>
                                <label class="relative flex items-center cursor-pointer">
                                    <input type="checkbox" name="is_active" value="1" {{ old('is_active', '1') ? 'checked' : '' }} class="sr-only peer">
                                    <div class="w-9 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-500"></div>
                                </label>
                            </div>
                        </div>

                    </div>
                </div>

                <div class="flex gap-2 mt-6 pt-4 border-t border-slate-200 sticky bottom-0 bg-slate-50/30">
                    <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg text-[0.8rem] font-bold hover:bg-blue-700 transition-all shadow-sm flex items-center justify-center gap-2">
                        <i data-lucide="save" class="w-4 h-4"></i> حفظ ونشر التصميم
                    </button>
                    <button type="button" @click="isDrawerOpen = false" class="bg-white text-slate-600 border border-slate-200 px-6 py-2 rounded-lg text-[0.8rem] font-bold hover:bg-slate-50 hover:text-slate-800 transition-all flex items-center justify-center gap-2 shadow-sm">
                        إلغاء
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
    const input    = document.getElementById('image-input');
    const preview  = document.getElementById('image-preview');
    const holder   = document.getElementById('drop-placeholder');
    const img      = document.getElementById('preview-img');
    const name     = document.getElementById('preview-name');

    if (input) {
        input.addEventListener('change', function () {
            showPreview(this.files[0]);
        });
    }

    function showPreview(file) {
        if (!file) return;

        const maxMB  = 5;
        const allowed = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];

        if (!allowed.includes(file.type)) {
            if(typeof showToast === 'function') showToast('نوع الملف غير مسموح به. يُسمح فقط بـ JPG, PNG, WEBP', 'error');
            else alert('نوع الملف غير مسموح به');
            clearImage();
            return;
        }
        if (file.size > maxMB * 1024 * 1024) {
            if(typeof showToast === 'function') showToast(`حجم الصورة كبير جداً. الحد الأقصى ${maxMB} MB`, 'warning');
            else alert('حجم الصورة كبير جداً');
            clearImage();
            return;
        }

        const reader = new FileReader();
        reader.onload = e => {
            img.src = e.target.result;
            name.textContent = file.name + ' (' + (file.size / 1024).toFixed(0) + ' KB)';
            preview.classList.remove('hidden');
            holder.classList.add('hidden');
            if (typeof lucide !== 'undefined') lucide.createIcons({ nodes: [preview] });
        };
        reader.readAsDataURL(file);
    }

    function clearImage() {
        if (input) input.value = '';
        if (img) img.src = '';
        if (preview) preview.classList.add('hidden');
        if (holder) holder.classList.remove('hidden');
    }

    const zone = document.getElementById('drop-zone');
    if (zone) {
        zone.addEventListener('dragover', e => { e.preventDefault(); zone.classList.add('border-orange-400','bg-orange-50'); });
        zone.addEventListener('dragleave', ()  => { zone.classList.remove('border-orange-400','bg-orange-50'); });
        zone.addEventListener('drop', e => {
            e.preventDefault();
            zone.classList.remove('border-orange-400','bg-orange-50');
            if (e.dataTransfer.files.length) {
                input.files = e.dataTransfer.files;
                showPreview(e.dataTransfer.files[0]);
            }
        });
    }
</script>
@endpush
@endsection
