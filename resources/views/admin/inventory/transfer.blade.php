@extends('layouts.admin')
@section('title', 'تحويل مخزون')
@section('content')
    <x-ui.page-header title="تحويل مخزون" description="نقل أصناف من المخزن الرئيسي لعهدة موظف أو العكس." :back="route('admin.stock')" :crumbs="['حركة المخزون' => route('admin.stock'), 'تحويل' => null]" />

    <form method="post" action="{{ route('admin.stock.transfer') }}" data-confirm="تأكيد تحويل الكميات؟">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
        <div class="grid grid-sidebar">
            <x-ui.panel title="الأصناف" icon="package" description="المتاح بيظهر تحت كل صنف حسب المخزن المحوَّل منه.">
                @include('admin.inventory.partials.lines', ['lineProducts' => $products, 'withCost' => false, 'stock' => $balances[old('from', $locations->first()?->id)] ?? collect()])
            </x-ui.panel>
            <div class="stack">
                <x-ui.panel title="بيانات التحويل" icon="arrow-left-right" tone="info">
                    <div class="form-grid form-grid--1">
                        <x-ui.select name="from" label="من مخزن" :options="$locations->pluck('name', 'id')" :value="$locations->first()?->id" required onchange="this.form.dataset.changed='1'" />
                        <x-ui.select name="to" label="إلى مخزن" :options="$locations->pluck('name', 'id')" :value="$locations->skip(1)->first()?->id" required />
                        <x-ui.input type="date" name="occurred_on" label="التاريخ" :value="\App\Support\CairoDate::today()" required />
                        <x-ui.input name="reason" label="السبب" required maxlength="2000" placeholder="مثال: عهدة توصيل طلبات اليوم" />
                    </div>
                    <x-slot:footer><button class="btn btn-primary btn-block"><i data-lucide="check"></i>تحويل</button></x-slot:footer>
                </x-ui.panel>
            </div>
        </div>
    </form>
    <script>
        // Show what is available in the chosen source location.
        window.__stockByLocation = @json($balances);
        document.addEventListener('change', e => {
            if (e.target.name !== 'from') return;
            const stock = window.__stockByLocation[e.target.value] || {};
            document.querySelectorAll('[data-line-product] option[value]').forEach(o => { if (o.value) o.dataset.stock = stock[o.value] ?? 0; });
            document.querySelectorAll('[data-line-product]').forEach(s => s.dispatchEvent(new Event('change', { bubbles: true })));
        });
    </script>
@endsection
