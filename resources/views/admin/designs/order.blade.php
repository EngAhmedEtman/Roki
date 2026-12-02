@extends('layouts.admin')

@section('breadcrumbs')
    <a href="{{ route('admin.designs.index') }}" class="text-slate-400 hover:text-blue-600">التصميمات</a>
    <i data-lucide="chevron-left" class="w-4 h-4 text-slate-300"></i>
    <span>ترتيب الظهور</span>
@endsection

@section('content')
<div class="design-order-page">
    <div class="order-intro">
        <div>
            <h1>رتّب أول انطباع لفرحتهم</h1>
            <p id="order-instructions">اسحب التصميم من علامة السحب لفوق أو تحت، وبعدها احفظ الترتيب. تقدر كمان تستخدم الأسهم.</p>
        </div>
        <a href="{{ route('admin.designs.index') }}">رجوع للتصميمات ←</a>
    </div>
    <form id="design-order-form" action="{{ route('admin.designs.order.update') }}" method="POST">
        @csrf
        @method('PUT')
        <input type="hidden" name="version" value="{{ $orderVersion }}">
        <div class="order-toolbar">
            <div>
                <strong>ترتيب ظهور الكروت على الموقع</strong>
                <p id="order-status" role="status" aria-live="polite">الموجود فوق بيظهر الأول. التصميم غير المفعّل بيحتفظ بمكانه لحد تفعيله.</p>
            </div>
            <button type="submit" class="order-save" @disabled($designs->isEmpty())>حفظ الترتيب</button>
        </div>
        @error('order')<p class="order-error" role="alert">{{ $message }}</p>@enderror
        @error('version')<p class="order-error" role="alert">{{ $message }}</p>@enderror
        <ul id="design-order-list" aria-label="التصميمات حسب ترتيب الظهور">
            @forelse($designs as $design)
                <li class="order-item" data-id="{{ $design->id }}">
                    <input type="hidden" name="order[]" value="{{ $design->id }}">
                    <button type="button" class="order-handle" aria-label="اسحب لترتيب {{ $design->title }}" aria-describedby="order-instructions" title="اسحب أو استخدم سهم لفوق أو تحت">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="5" r="1.6"/><circle cx="15" cy="5" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="19" r="1.6"/><circle cx="15" cy="19" r="1.6"/></svg>
                    </button>
                    @if($design->image_url)
                        <img src="{{ $design->image_url }}" alt="{{ $design->title }}" width="64" height="84" loading="lazy" draggable="false">
                    @else
                        <span class="order-placeholder" aria-hidden="true">✦</span>
                    @endif
                    <div class="order-item-details">
                        <strong>{{ $design->title }}</strong>
                        <span class="order-badge {{ $design->is_active ? 'is-active' : '' }}">{{ $design->is_active ? 'ظاهر على الموقع' : 'غير مفعّل' }}</span>
                    </div>
                    <div class="order-arrows">
                        <button type="button" data-move="up" aria-label="تحريك {{ $design->title }} لأعلى" title="تحريك لأعلى">↑</button>
                        <button type="button" data-move="down" aria-label="تحريك {{ $design->title }} لأسفل" title="تحريك لأسفل">↓</button>
                    </div>
                </li>
            @empty
                <li class="order-empty">أضف تصميمات الأول، وهتقدر ترتّبها من هنا.</li>
            @endforelse
        </ul>
    </form>
</div>
@endsection

@push('scripts')
    @vite('resources/js/design-order.js')
@endpush
