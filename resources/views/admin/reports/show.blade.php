@extends('layouts.admin')
@section('title', $report['title'])
@php
    $tabs = ['daily' => 'اليومي', 'monthly' => 'الأرباح الشهرية', 'partners' => 'الشركاء', 'courier' => 'أراميكس', 'inventory' => 'المخزون', 'custody' => 'العهد', 'suppliers' => 'الموردون', 'salaries' => 'الرواتب'];
    $isDaily = $kind === 'daily';
    $field = $isDaily ? 'date' : 'month';
    $period = $report['period'];
    $prev = $isDaily ? \Carbon\Carbon::parse($period)->subDay()->toDateString() : \Carbon\Carbon::parse($period.'-01')->subMonthNoOverflow()->format('Y-m');
    $next = $isDaily ? \Carbon\Carbon::parse($period)->addDay()->toDateString() : \Carbon\Carbon::parse($period.'-01')->addMonthNoOverflow()->format('Y-m');
    $icons = ['صافي الربح' => ['trending-up', 'success'], 'المبيعات' => ['shopping-bag', 'primary'], 'المصروفات' => ['receipt', 'danger'], 'تكلفة الطلبات' => ['package', 'warning']];
    $tones = ['primary', 'success', 'info', 'violet', 'warning', 'neutral'];
@endphp
@section('content')
    <x-ui.page-header :title="$report['title']" :description="'الفترة: '.$period">
        <button type="button" class="btn btn-outline" onclick="print()"><i data-lucide="printer"></i>طباعة</button>
        @can('reports.export')<a class="btn btn-outline" href="{{ route('admin.reports.export', ['kind' => $kind] + request()->query()) }}"><i data-lucide="file-spreadsheet"></i>تصدير Excel</a>@endcan
    </x-ui.page-header>

    <nav class="tabs no-print" aria-label="التقارير">
        @foreach($tabs as $key => $label)
            @can(\App\Http\Controllers\ReportController::ABILITIES[$key])
                <a href="{{ route('admin.reports.'.$key) }}" @if($kind === $key) aria-current="page" @endif>{{ $label }}</a>
            @endcan
        @endforeach
    </nav>

    <form class="toolbar no-print" method="get">
        <a class="btn btn-outline btn-icon" href="{{ request()->fullUrlWithQuery([$field => $prev]) }}" aria-label="السابق" title="السابق"><i data-lucide="chevron-right"></i></a>
        <x-ui.input :type="$isDaily ? 'date' : 'month'" :name="$field" :label="$isDaily ? 'اليوم' : 'الشهر'" :value="$period" required onchange="this.form.submit()" />
        <a class="btn btn-outline btn-icon" href="{{ request()->fullUrlWithQuery([$field => $next]) }}" aria-label="التالي" title="التالي"><i data-lucide="chevron-left"></i></a>
        <div class="toolbar__actions">
            <a class="btn btn-ghost" href="{{ url()->current() }}">{{ $isDaily ? 'اليوم' : 'الشهر الحالي' }}</a>
        </div>
    </form>

    <div class="print-only mb-4"><img src="{{ route('brand.logo') }}" alt="Roki" width="80"><p>{{ $report['title'] }} · {{ $period }} · طُبع في {{ now('Africa/Cairo')->format('d/m/Y H:i') }}</p></div>

    @if($report['summary'])
        <div class="metrics">
            @foreach($report['summary'] as $label => $value)
                @php [$icon, $tone] = $icons[$label] ?? ['chart-no-axes-column', $tones[$loop->index % count($tones)]]; @endphp
                @if(in_array($label, $report['money_summary'], true))
                    <x-ui.metric :label="$label" :cents="(int) $value" :icon="$icon" :tone="$tone" :class="$label === 'صافي الربح' && $value < 0 ? 'text-danger' : ''" />
                @else
                    <x-ui.metric :label="$label" :value="is_numeric($value) ? number_format($value) : $value" :icon="$icon" :tone="$tone" />
                @endif
            @endforeach
        </div>
    @endif

    @if(! empty($report['chart']))
        @php $maximum = max(1, max(array_column($report['chart'], 'المبيعات'))); @endphp
        <x-ui.panel title="المبيعات حسب يوم التسليم" icon="chart-column">
            <div class="bars" role="img" aria-label="رسم المبيعات اليومية، والأرقام في جدول المبيعات اليومية">
                @foreach($report['chart'] as $day)
                    <span style="height: {{ max(1, intdiv($day['المبيعات'] * 100, $maximum)) }}%" title="{{ $day['اليوم'] }}: {{ \App\Support\Money::number($day['المبيعات'], true) }} ج.م"></span>
                @endforeach
            </div>
            <div class="bars-axis"><span>{{ $report['chart'][0]['اليوم'] ?? '' }}</span><span>{{ end($report['chart'])['اليوم'] ?? '' }}</span></div>
        </x-ui.panel>
    @endif

    <div class="stack mt-4">
        @foreach($report['sections'] as $title => $rows)
            <x-ui.panel :title="$title" flush>
                @if($rows)
                    <x-ui.table>
                        <thead><tr>@foreach(array_keys($rows[0]) as $label)<th @class(['num' => in_array($label, $report['money_columns'], true)])>{{ $label }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach($rows as $row)
                                <tr>
                                    @foreach($row as $label => $value)
                                        <td data-label="{{ $label }}" @class(['num' => in_array($label, $report['money_columns'], true), 'cell-main' => $loop->first])>
                                            @if(in_array($label, $report['money_columns'], true))<x-ui.money :cents="(int) $value" />@elseif($loop->first)<span class="cell-title">{{ $value }}</span>@else{{ $value }}@endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </x-ui.table>
                @else
                    <x-ui.empty title="لا توجد بيانات في هذه الفترة" />
                @endif
            </x-ui.panel>
        @endforeach
    </div>
@endsection
