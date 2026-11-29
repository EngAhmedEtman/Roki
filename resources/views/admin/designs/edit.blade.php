@extends('layouts.admin')

@section('breadcrumbs')
    <a href="{{ route('admin.dashboard') }}" class="text-slate-400 hover:text-blue-600 transition-colors">الرئيسية</a>
    <i data-lucide="chevron-left" class="w-4 h-4 text-slate-300"></i>
    <a href="{{ route('admin.designs.index') }}" class="text-slate-400 hover:text-blue-600 transition-colors">التصميمات</a>
    <i data-lucide="chevron-left" class="w-4 h-4 text-slate-300"></i>
    <span class="text-slate-800">تعديل تصميم</span>
@endsection

@section('content')
<div class="mb-8">
    <div class="flex items-center gap-4 mb-2">
        <a href="{{ route('admin.designs.index') }}" class="text-slate-400 hover:text-slate-600">
            <i data-lucide="arrow-right" class="w-5 h-5"></i>
        </a>
        <h1 class="text-2xl font-bold text-slate-800">تعديل التصميم</h1>
    </div>
</div>

<div class="bg-white rounded-2xl shadow-xl shadow-slate-200/40 border border-slate-100 p-8 max-w-5xl transition-all duration-300">
    <form action="{{ route('admin.designs.update', $design) }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
            {{-- Column 1: Text Inputs --}}
            <div class="col-span-1 md:col-span-2 lg:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-6 items-start h-fit">

                {{-- Title --}}
                <div class="col-span-1">
                    <label class="block text-sm font-bold text-slate-700 mb-1.5">
                        عنوان التصميم <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        name="title"
                        value="{{ old('title', $design->title) }}"
                        class="w-full border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/50 focus:border-blue-500 transition-all shadow-sm bg-slate-50 focus:bg-white {{ $errors->has('title') ? 'border-rose-400 bg-rose-50 focus:ring-rose-500/50' : 'border-slate-200' }}"
                    >
                    @error('title')
                        <p class="field-error mt-1 text-rose-500 text-xs font-bold flex items-center gap-1">
                            <i data-lucide="alert-circle" class="w-3.5 h-3.5"></i> {{ $message }}
                        </p>
                    @enderror
                </div>

                {{-- Subtitle --}}
                <div class="col-span-1">
                    <label class="block text-sm font-bold text-slate-700 mb-1.5">وصف قصير</label>
                    <input
                        type="text"
                        name="subtitle"
                        value="{{ old('subtitle', $design->subtitle) }}"
                        class="w-full border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/50 focus:border-blue-500 transition-all shadow-sm bg-slate-50 focus:bg-white {{ $errors->has('subtitle') ? 'border-rose-400 bg-rose-50 focus:ring-rose-500/50' : 'border-slate-200' }}"
                        placeholder="مثال: تصميم كلاسيكي راقي"
                    >
                    @error('subtitle')
                        <p class="field-error mt-1 text-rose-500 text-xs font-bold flex items-center gap-1">
                            <i data-lucide="alert-circle" class="w-3.5 h-3.5"></i> {{ $message }}
                        </p>
                    @enderror
                </div>

                {{-- Admin Notes --}}
                <div class="col-span-1 md:col-span-2 bg-amber-50/50 border border-amber-200/50 rounded-lg p-4 relative overflow-hidden">
                    <div class="absolute top-0 right-0 w-1 h-full bg-amber-400"></div>
                    <label class="block text-sm font-bold text-amber-800 mb-1.5 flex items-center gap-2">
                        <i data-lucide="lock" class="w-4 h-4"></i> ملاحظات الإدارة (خاصة)
                    </label>
                    <textarea
                        name="notes"
                        rows="2"
                        class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-amber-500/50 focus:border-amber-500 transition-all shadow-sm bg-white border-amber-200/50 resize-none text-sm"
                        placeholder="أضف ملاحظة خاصة لا تظهر للعميل..."
                    >{{ old('notes', $design->notes) }}</textarea>
                </div>

                {{-- Link --}}
                <div class="col-span-1 md:col-span-2">
                    <label class="block text-sm font-bold text-slate-700 mb-1.5">رابط خارجي (اختياري)</label>
                    <input
                        type="url"
                        name="link"
                        value="{{ old('link', $design->link) }}"
                        dir="ltr"
                        class="w-full border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/50 focus:border-blue-500 transition-all shadow-sm bg-slate-50 focus:bg-white border-slate-200"
                        placeholder="https://"
                    >
                    @error('link')
                        <p class="field-error mt-1 text-rose-500 text-xs font-bold flex items-center gap-1"><i data-lucide="alert-circle" class="w-3.5 h-3.5"></i> {{ $message }}</p>
                    @enderror
                </div>

            </div>

            {{-- Column 2: Image & Status --}}
            <div class="col-span-1 space-y-6">
                {{-- Image --}}
                <div>
                    <label class="block text-sm font-bold text-slate-700 mb-2">صورة التصميم</label>

                    @if($design->image_url)
                        <div class="mb-4 p-4 bg-slate-50/80 rounded-2xl border border-slate-200 flex flex-col items-center gap-3">
                            <img src="{{ $design->image_url }}" alt="{{ $design->title }}" class="h-32 w-full object-cover rounded-xl shadow-sm">
                            <div class="text-center">
                                <p class="text-sm font-bold text-slate-700">الصورة الحالية</p>
                                <p class="text-[11px] text-slate-500 mt-0.5">ارفع صورة جديدة لاستبدالها، أو اتركها</p>
                            </div>
                        </div>
                    @endif

                    <div id="drop-zone"
                        class="relative border-2 border-dashed rounded-2xl p-6 text-center cursor-pointer transition-all duration-300
                               {{ $errors->has('image') ? 'border-rose-400 bg-rose-50' : 'border-slate-300 hover:border-blue-500 hover:bg-blue-50/50 bg-slate-50/50' }}">
                        <input type="file" id="image-input" name="image" accept="image/*" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10">

                        <div id="drop-placeholder" class="py-2">
                            <div class="w-12 h-12 bg-white rounded-full shadow-sm flex items-center justify-center mx-auto mb-3">
                                <i data-lucide="upload-cloud" class="w-5 h-5 text-blue-500"></i>
                            </div>
                            <p class="text-sm font-bold text-slate-700 mb-1">صورة جديدة</p>
                            <p class="text-[11px] text-slate-500 font-medium">PNG, JPG, WEBP (حتى 5MB)</p>
                        </div>

                        <div id="image-preview" class="hidden relative z-20">
                            <img id="preview-img" src="" alt="معاينة" class="max-h-40 mx-auto rounded-xl shadow-md border border-slate-200">
                            <p id="preview-name" class="text-xs font-medium text-slate-500 mt-3 truncate px-2"></p>
                            <button type="button" onclick="clearImage()" class="mt-2 text-xs text-rose-500 hover:text-rose-700 font-bold flex items-center gap-1 mx-auto bg-rose-50 px-3 py-1.5 rounded-lg transition-colors">
                                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> إزالة الاختيار
                            </button>
                        </div>
                    </div>
                    @error('image')
                        <p class="field-error mt-2 text-rose-500 text-xs font-bold flex items-center gap-1">
                            <i data-lucide="alert-circle" class="w-3.5 h-3.5"></i> {{ $message }}
                        </p>
                    @enderror
                </div>

                {{-- is_active --}}
                <div class="bg-slate-50 rounded-2xl p-5 border border-slate-100 mt-auto">
                    <label class="flex items-center gap-3 cursor-pointer group">
                        <div class="relative flex items-center">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $design->is_active) ? 'checked' : '' }}
                                class="sr-only peer">
                            <div class="w-11 h-6 bg-slate-300 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-blue-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600"></div>
                        </div>
                        <div class="flex flex-col">
                            <span class="text-sm font-bold text-slate-800 group-hover:text-blue-600 transition-colors">تفعيل التصميم</span>
                        </div>
                    </label>
                </div>
            </div>
        </div>

        <div class="flex gap-3 mt-8 pt-6 border-t border-slate-100">
            <button type="submit"
                class="bg-gradient-to-r from-blue-600 to-indigo-600 text-white px-5 py-2 rounded-lg text-sm font-bold hover:from-blue-700 hover:to-indigo-700 transition-all shadow-md shadow-blue-500/30 flex items-center gap-2 transform hover:-translate-y-0.5">
                <i data-lucide="save" class="w-4 h-4"></i>
                تحديث التصميم
            </button>
            <a href="{{ route('admin.designs.index') }}"
                class="bg-white text-slate-600 border border-slate-200 px-5 py-2 rounded-lg text-sm font-bold hover:bg-slate-50 hover:text-slate-800 transition-all flex items-center gap-2">
                إلغاء
            </a>
        </div>
    </form>
</div>

@push('scripts')
<script>
    const input   = document.getElementById('image-input');
    const preview = document.getElementById('image-preview');
    const holder  = document.getElementById('drop-placeholder');
    const img     = document.getElementById('preview-img');
    const name    = document.getElementById('preview-name');

    input.addEventListener('change', function () {
        showPreview(this.files[0]);
    });

    function showPreview(file) {
        if (!file) return;
        const maxMB  = 5;
        const allowed = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];

        if (!allowed.includes(file.type)) {
            showToast('نوع الملف غير مسموح به. يُسمح فقط بـ JPG, PNG, WEBP', 'error');
            clearImage(); return;
        }
        if (file.size > maxMB * 1024 * 1024) {
            showToast(`حجم الصورة كبير جداً (${(file.size / 1024 / 1024).toFixed(1)} MB). الحد الأقصى ${maxMB} MB`, 'warning');
            clearImage(); return;
        }

        const reader = new FileReader();
        reader.onload = e => {
            img.src = e.target.result;
            name.textContent = file.name + ' (' + (file.size / 1024).toFixed(0) + ' KB)';
            preview.classList.remove('hidden');
            holder.classList.add('hidden');
            lucide.createIcons({ nodes: [preview] });
            showToast('سيتم ضغط الصورة وتحويلها إلى WebP تلقائياً عند الحفظ 🗜️', 'info', 4000);
        };
        reader.readAsDataURL(file);
    }

    function clearImage() {
        input.value = '';
        img.src = '';
        preview.classList.add('hidden');
        holder.classList.remove('hidden');
    }

    const zone = document.getElementById('drop-zone');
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
</script>
@endpush
@endsection
