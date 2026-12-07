@extends('layouts.admin')
@section('title', 'الستوك اليدوي')
@php
    use App\Models\ManualStockMovement;
    use App\Support\StockQuantity;
    use Illuminate\Support\Str;
    $stockOptions = $choices->mapWithKeys(fn ($item) => [$item->id => $item->name.' · '.$item->unit])->all();
    $stockValues = $choices->mapWithKeys(fn ($item) => [$item->id => ['quantity' => $item->quantity_milli, 'unit' => $item->unit]])->all();
@endphp
@section('content')
<div class="simple-accounts manual-stock" data-manual-stock data-stock-values="{{ json_encode($stockValues) }}">
    <x-ui.page-header title="الستوك اليدوي" description="تابع الموجود عندك بإضافات وسحوبات يدوية، مستقل عن منتجات ومخزون السيستم.">
        @can('simple_accounts.manage')<a class="btn btn-outline" href="{{ route('admin.simple-accounts.index') }}"><i data-lucide="notebook-pen" aria-hidden="true"></i>الحسابات المبسطة</a>@endcan
        <button type="button" class="btn btn-outline" data-modal-open="manual-item-modal"><i data-lucide="package-plus" aria-hidden="true"></i>منتج جديد</button>
        @if($choices->isNotEmpty())<button type="button" class="btn btn-primary" data-modal-open="manual-movement-modal"><i data-lucide="arrow-left-right" aria-hidden="true"></i>تسجيل حركة</button>@endif
    </x-ui.page-header>
    <div class="simple-stock-metrics">
        <x-ui.metric label="المنتجات المسجلة" :value="$counts['all']" icon="boxes" tone="primary" />
        <x-ui.metric label="منتجات متوفرة" :value="$counts['available']" icon="package-check" tone="success" />
        <x-ui.metric label="منتجات خلصت" :value="$counts['empty']" icon="package-x" tone="warning" />
    </div>
    <x-ui.panel title="المنتجات والكميات" description="إضافة أو سحب حسب اللي حصل فعليًا، وتسوية الكمية وقت الجرد." icon="package" :flush="true">
        <form method="get" action="{{ route('admin.manual-stock.index') }}" class="simple-history-filters">
            <x-ui.input name="q" label="ابحث عن منتج" :value="$filters['q'] ?? ''" placeholder="اسم المنتج…" />
            <x-ui.select name="availability" label="التوفر" :value="$filters['availability'] ?? ''" :options="['' => 'كل المنتجات', 'available' => 'متوفر', 'empty' => 'خلص']" />
            <button type="submit" class="btn btn-outline"><i data-lucide="search" aria-hidden="true"></i>بحث</button>
            @if(! empty($filters['q']) || ! empty($filters['availability']))<a href="{{ route('admin.manual-stock.index') }}" class="btn btn-ghost">مسح الفلتر</a>@endif
        </form>
        @if($items->isEmpty())
            <x-ui.empty icon="boxes" :title="$counts['all'] ? 'لا توجد منتجات مطابقة' : 'ابدأ بأول منتج عندك'" text="ضيف اسم المنتج ووحدته والكمية الموجودة حاليًا."><button type="button" class="btn btn-primary" data-modal-open="manual-item-modal">منتج جديد</button></x-ui.empty>
        @else
            <x-ui.table><thead><tr><th>المنتج</th><th class="num">الموجود حاليًا</th><th>الحالة</th><th>تحديث الكمية</th><th></th></tr></thead><tbody>
                @foreach($items as $item)
                <tr data-stock-item="{{ $item->id }}">
                    <td data-label="المنتج">@if($item->image_path)<a href="{{ route('admin.manual-stock.items.image', ['item' => $item, 'v' => $item->image_sha256]) }}" target="_blank" rel="noopener"><img class="manual-stock-thumb" src="{{ route('admin.manual-stock.items.image', ['item' => $item, 'v' => $item->image_sha256]) }}" alt="{{ $item->name }}" loading="lazy"></a>@endif<strong>{{ $item->name }}</strong><small class="cell-sub">{{ $item->unit }}</small></td>
                    <td data-label="الموجود حاليًا" class="num"><bdi class="manual-quantity">{{ StockQuantity::number($item->quantity_milli) }}</bdi> <small>{{ $item->unit }}</small></td>
                    <td data-label="الحالة"><span class="badge tone-{{ $item->quantity_milli ? 'success' : 'warning' }}">{{ $item->quantity_milli ? 'متوفر' : 'خلص' }}</span></td>
                    <td data-label="تحديث الكمية"><div class="manual-stock-actions">
                        @foreach(['in' => ['plus', 'إضافة'], 'out' => ['minus', 'سحب'], 'count' => ['sliders-horizontal', 'تسوية']] as $type => [$icon, $label])
                            <button type="button" class="btn {{ $type === 'in' ? 'btn-soft' : 'btn-outline' }} btn-sm" data-modal-open="manual-movement-modal" data-fill="{{ json_encode(['item_id' => $item->id, 'type' => $type]) }}" aria-label="{{ $label }} كمية {{ $item->name }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i>{{ $label }}</button>
                        @endforeach
                    </div></td>
                    <td data-label="بيانات المنتج" class="actions"><button type="button" class="btn btn-ghost btn-icon" data-modal-open="manual-item-modal" data-action="{{ route('admin.manual-stock.items.update', $item) }}" data-title="تعديل {{ $item->name }}" data-fill="{{ json_encode(['name' => $item->name, 'unit' => $item->unit, 'editing' => '1']) }}" aria-label="تعديل {{ $item->name }}"><i data-lucide="pencil" aria-hidden="true"></i></button></td>
                </tr>
                @endforeach
            </tbody></x-ui.table>
            <div class="pagination-wrap">{{ $items->links() }}</div>
        @endif
    </x-ui.panel>
    <x-ui.panel title="سجل حركة الستوك" description="كل إضافة وسحب وتسوية، مع الكمية قبل وبعد التسجيل." icon="history" :flush="true" class="simple-history">
        <form method="get" action="{{ route('admin.manual-stock.index') }}" class="simple-history-filters"><x-ui.select name="item" label="المنتج" :options="$stockOptions" placeholder="كل المنتجات" :value="$filters['item'] ?? ''" /><button type="submit" class="btn btn-outline">عرض الحركات</button>@if(! empty($filters['item']))<a class="btn btn-ghost" href="{{ route('admin.manual-stock.index') }}">كل المنتجات</a>@endif</form>
        @if($movements->isEmpty())<x-ui.empty icon="arrow-left-right" title="لا توجد حركات بعد" text="الحركات الجديدة هتظهر هنا أول ما تسجلها." />@else
            <x-ui.table><thead><tr><th>التاريخ</th><th>المنتج</th><th>الحركة</th><th class="num">التغيير</th><th class="num">قبل التسجيل</th><th class="num">بعد التسجيل</th><th>التفاصيل</th></tr></thead><tbody>
                @foreach($movements as $movement)<tr>
                    <td data-label="التاريخ"><bdi>{{ $movement->created_at->timezone('Africa/Cairo')->format('Y/m/d H:i') }}</bdi></td><td data-label="المنتج">{{ $movement->item->name }}</td>
                    <td data-label="الحركة"><span class="badge tone-{{ $movement->type === 'out' ? 'danger' : ($movement->type === 'in' ? 'success' : 'neutral') }}">{{ ManualStockMovement::TYPES[$movement->type] }}</span></td>
                    <td data-label="التغيير" class="num"><bdi class="manual-quantity {{ $movement->quantity_milli > 0 ? 'amount-in' : 'amount-out' }}">{{ $movement->quantity_milli > 0 ? '+' : '' }}{{ StockQuantity::number($movement->quantity_milli) }}</bdi> <small>{{ $movement->item->unit }}</small></td>
                    <td data-label="قبل التسجيل" class="num"><bdi>{{ StockQuantity::number($movement->before_milli) }}</bdi></td><td data-label="بعد التسجيل" class="num"><bdi>{{ StockQuantity::number($movement->after_milli) }}</bdi></td><td data-label="التفاصيل" class="simple-history-note">{{ $movement->notes ?: '—' }}</td>
                </tr>@endforeach
            </tbody></x-ui.table><div class="pagination-wrap">{{ $movements->links() }}</div>
        @endif
    </x-ui.panel>
</div>
@endsection
@push('modals')
<x-ui.modal id="manual-item-modal" title="منتج جديد في الستوك اليدوي" description="اكتب اسم المنتج ووحدته، والكمية الموجودة عند البداية." :action="route('admin.manual-stock.items.store')" :files="true" submit="حفظ المنتج" icon="package-plus" class="simple-accounts manual-stock">
    <input type="hidden" name="idempotency_key" value="{{ old('_modal') === 'manual-item-modal' ? old('idempotency_key', (string) Str::uuid()) : (string) Str::uuid() }}"><input type="hidden" name="editing" value="{{ old('editing', '0') }}">
    <div class="form-grid"><x-ui.input name="name" label="اسم المنتج" required maxlength="160" placeholder="مثال: شوكولاتة خام" :span="true" autofocus /><x-ui.input name="unit" label="وحدة القياس" value="قطعة" required maxlength="30" placeholder="قطعة، كجم، رول…" />
        <div data-depends="editing" data-depends-value="0"><x-ui.input name="opening_quantity" label="الكمية الموجودة حاليًا" value="0" required inputmode="decimal" dir="ltr" data-quantity hint="تقدر تستخدم لحد 3 منازل عشرية." /></div>
        <div class="field span-full"><label class="field__label" for="manual-image">صورة المنتج (اختياري)</label><input type="file" name="image" id="manual-image" accept="image/jpeg,image/png,image/webp"><small class="field__hint">JPG أو PNG أو WebP · حتى 8 ميجا. اتركه فارغًا للاحتفاظ بالصورة الحالية.</small></div>
    </div>
</x-ui.modal>
@if($choices->isNotEmpty())
<x-ui.modal id="manual-movement-modal" title="تسجيل حركة ستوك" description="اختار المنتج ونوع الحركة، وراجع الكمية بعد التسجيل." :action="route('admin.manual-stock.move')" submit="حفظ الحركة" icon="arrow-left-right" class="simple-accounts manual-stock">
    <input type="hidden" name="idempotency_key" value="{{ old('_modal') === 'manual-movement-modal' ? old('idempotency_key', (string) Str::uuid()) : (string) Str::uuid() }}"><input type="hidden" name="expected_quantity" value="{{ old('expected_quantity', '') }}">
    <div class="form-grid">
        <x-ui.select name="item_id" label="المنتج" :options="$stockOptions" placeholder="اختار المنتج" required :span="true" id="manual-move-item" />
        <x-ui.select name="type" label="نوع الحركة" :options="['in' => 'إضافة للستوك', 'out' => 'سحب من الستوك', 'count' => 'تحديد الكمية الفعلية']" value="in" required id="manual-move-type" />
        <x-ui.input name="quantity" label="الكمية" required inputmode="decimal" dir="ltr" data-quantity id="manual-move-quantity" />
        <p class="field__hint span-full" id="manual-move-help">في الإضافة والسحب اكتب كمية الحركة فقط. في التسوية اكتب إجمالي الموجود فعليًا.</p>
        <x-ui.input name="notes" label="التفاصيل (اختياري)" placeholder="مثال: شراء جديد، تنفيذ أوردر، تصحيح جرد…" maxlength="500" :span="true" />
    </div>
    <div class="simple-preview" aria-live="polite"><div><span>الموجود حاليًا</span><strong data-stock-before>—</strong></div><div><span>الموجود بعد الحركة</span><strong data-stock-after>—</strong></div><p class="simple-preview-error" data-stock-error hidden></p></div>
</x-ui.modal>
@endif
@endpush
@section('quick-add')
    <a href="#manual-item-modal" data-modal-open="manual-item-modal"><span class="icon-tile"><i data-lucide="package-plus" aria-hidden="true"></i></span>منتج جديد</a>
    @if($choices->isNotEmpty())<a href="#manual-movement-modal" data-modal-open="manual-movement-modal"><span class="icon-tile"><i data-lucide="arrow-left-right" aria-hidden="true"></i></span>حركة ستوك</a>@endif
@endsection
