@extends('layouts.admin')
@section('title', 'جرد المخزون')
@section('content')
    <x-ui.page-header title="جرد المخزون" description="اكتب الكمية الفعلية اللي عدّيتها. اللي تسيبه فاضي مش بيتغير، والفرق بيتسجل تسوية جرد." :back="route('admin.stock')" :crumbs="['حركة المخزون' => route('admin.stock'), 'جرد' => null]" />

    <form method="get" class="toolbar">
        <x-ui.select name="location" label="المخزن" :options="$locations->pluck('name', 'id')" :value="$location" onchange="this.form.submit()" />
    </form>

    <form method="post" action="{{ route('admin.stock.adjust') }}" data-confirm="تسجيل فروقات الجرد؟">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
        <input type="hidden" name="stock_location_id" value="{{ $location }}">
        <div class="grid grid-sidebar">
            <x-ui.panel title="الأصناف المخزنية" flush>
                @if($products->isEmpty())
                    <x-ui.empty title="لا توجد أصناف مخزنية" icon="package" />
                @else
                    <x-ui.table>
                        <thead><tr><th>الصنف</th><th class="num">الرصيد بالنظام</th><th style="width:160px">الكمية الفعلية</th></tr></thead>
                        <tbody>
                            @foreach($products as $product)
                                <tr>
                                    <td class="cell-main"><span class="cell-title">{{ $product->name }}</span><span class="cell-sub">{{ $product->category?->name }}</span></td>
                                    <td data-label="بالنظام" class="num">{{ number_format($quantities[$product->id] ?? 0) }} {{ $product->unit }}</td>
                                    <td data-label="الفعلي"><div class="field"><input type="number" name="counts[{{ $product->id }}]" value="{{ old('counts.'.$product->id) }}" min="0" inputmode="numeric" placeholder="بدون تغيير" aria-label="الكمية الفعلية لـ {{ $product->name }}"></div></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-ui.table>
                @endif
            </x-ui.panel>
            <x-ui.panel title="بيانات الجرد" icon="clipboard-check" tone="warning">
                <div class="form-grid form-grid--1">
                    <x-ui.input type="date" name="occurred_on" label="تاريخ الجرد" :value="\App\Support\CairoDate::today()" required />
                    <x-ui.input name="reason" label="ملاحظة" required maxlength="2000" value="جرد دوري" />
                </div>
                <x-slot:footer><button class="btn btn-primary btn-block"><i data-lucide="check"></i>تسجيل الجرد</button></x-slot:footer>
            </x-ui.panel>
        </div>
    </form>
@endsection
