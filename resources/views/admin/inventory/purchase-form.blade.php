@extends('layouts.admin')
@section('title', 'فاتورة شراء جديدة')
@section('content')
    <x-ui.page-header title="فاتورة شراء جديدة" description="سعر الوحدة في الفاتورة بيبقى سعر التكلفة الحالي للصنف — والمخزون الموجود بيتقيّم بيه." :back="route('admin.purchases')" :crumbs="['المشتريات' => route('admin.purchases'), 'فاتورة جديدة' => null]" />

    <form method="post" action="{{ route('admin.purchases.store') }}" data-confirm="تسجيل فاتورة الشراء وإضافة الكميات للمخزون؟">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
        <div class="grid grid-sidebar">
            <div class="stack">
                <x-ui.panel title="بيانات الفاتورة" icon="file-text">
                    <div class="form-grid form-grid--3">
                        <div class="field">
                            <x-ui.select name="supplier_id" label="المورد" :options="$suppliers->pluck('name', 'id')" placeholder="اختر المورد" required />
                            @can('inventory.manage')<a class="link text-xs" href="{{ route('admin.suppliers', ['new' => 1]) }}">+ مورد جديد</a>@endcan
                        </div>
                        <x-ui.input type="date" name="occurred_on" label="تاريخ الشراء" :value="\App\Support\CairoDate::today()" required />
                        <x-ui.input name="reference" label="رقم فاتورة المورد" maxlength="100" hint="اختياري" />
                    </div>
                </x-ui.panel>
                @if($toBuy->isNotEmpty())
                    <x-ui.panel title="مطلوب شراؤه للطلبات" description="الطلبات اللي لسه تحت التجهيز + اللي اتخصم بالسالب − الموجود في المخزن والعهد." icon="shopping-basket" tone="warning" flush>
                        <x-slot:actions>
                            @if(! request()->boolean('fill'))<a class="btn btn-soft btn-sm" href="{{ route('admin.purchases.create', ['fill' => 1]) }}"><i data-lucide="list-plus"></i>املأ الفاتورة بالمطلوب</a>@endif
                        </x-slot:actions>
                        <x-ui.table>
                            <thead><tr><th>الصنف</th><th class="num">الموجود</th><th class="num">محجوز لطلبات</th><th class="num">المطلوب شراؤه</th></tr></thead>
                            <tbody>
                                @foreach($toBuy as $row)
                                    <tr>
                                        <td class="cell-main"><a class="cell-title" href="{{ route('admin.products.show', $row['product']) }}">{{ $row['product']->name }}</a></td>
                                        <td data-label="الموجود" class="num @if($row['on_hand'] < 0) text-danger @endif">{{ number_format($row['on_hand']) }}</td>
                                        <td data-label="محجوز" class="num">{{ number_format($row['reserved']) }}</td>
                                        <td data-label="المطلوب" class="num font-bold text-danger">{{ number_format($row['need']) }} <span class="text-muted text-xs">{{ $row['product']->unit }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </x-ui.table>
                    </x-ui.panel>
                @endif
                <x-ui.panel title="الأصناف" description="الأصناف «عند الطلب» بتدخل المخزن الرئيسي وبتغطي الطلبات اللي استخدمتها." icon="package">
                    @include('admin.inventory.partials.lines', ['lineProducts' => $products, 'withCost' => true, 'locations' => $locations, 'stock' => $quantities, 'defaultLocation' => $locations->keys()->first(), 'rows' => $fill])
                    @if($products->isEmpty())
                        <div class="callout tone-warning mt-3">مفيش أصناف نشطة. <a class="link" href="{{ route('admin.products', ['new' => 1]) }}">ضيف صنف الأول</a>.</div>
                    @endif
                </x-ui.panel>
            </div>
            <div class="stack" style="position: sticky; top: 80px">
                <x-ui.panel title="الدفع" icon="wallet" tone="success">
                    <dl class="summary-list mb-4">
                        <div class="is-total"><dt>إجمالي الفاتورة</dt><dd data-lines-total>0 ج.م</dd></div>
                    </dl>
                    <div class="form-grid form-grid--1">
                        <x-ui.money-input name="paid" label="المدفوع الآن" :required="false" value="" hint="الباقي بيتسجل دين على المورد." />
                        <x-ui.account-select name="account_id" label="اتدفع من" />
                    </div>
                    <x-slot:footer>
                        <button class="btn btn-primary"><i data-lucide="check"></i>حفظ الفاتورة</button>
                        <button class="btn btn-ghost" name="add_another" value="1">حفظ وفاتورة تانية</button>
                    </x-slot:footer>
                </x-ui.panel>
            </div>
        </div>
    </form>
@endsection
