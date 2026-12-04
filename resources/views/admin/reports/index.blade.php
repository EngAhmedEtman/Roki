@extends('layouts.admin')
@section('title', 'التقارير')
@section('content')
    <x-ui.page-header title="التقارير" description="اختار التقرير اللي محتاجه — كل تقرير بيفتح في صفحته وتقدر تغيّر اليوم أو الشهر وتطبعه أو تصدّره." />

    @if($reports->isEmpty())
        <x-ui.empty title="مفيش تقارير متاحة لصلاحياتك" icon="chart-column" />
    @else
        <div class="report-grid">
            @foreach($reports as $kind => [$title, $text, $icon, $tone])
                <a class="report-card" href="{{ route('admin.reports.'.$kind) }}">
                    <span class="icon-tile tone-{{ $tone }}"><i data-lucide="{{ $icon }}"></i></span>
                    <span class="report-card__body"><strong>{{ $title }}</strong><span>{{ $text }}</span></span>
                    <i data-lucide="chevron-left" class="report-card__arrow"></i>
                </a>
            @endforeach
        </div>
    @endif
@endsection
