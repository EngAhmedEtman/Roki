@extends('layouts.admin')

@section('content')
<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div><h1 class="text-2xl font-bold text-slate-800">استوديو الطباعة</h1><p class="text-slate-500 mt-1">نسخ العملاء، بالمقاس اللي تختاره بالسنتيمتر.</p></div>
    <a href="{{ route('admin.print-studio.create') }}" class="bg-violet-700 text-white px-5 py-3 rounded-xl font-bold">+ تصميم جديد</a>
</div>
<div class="bg-violet-50 border border-violet-100 rounded-xl p-4 mb-5 text-violet-950 flex flex-wrap gap-3 items-center justify-between">
    <p>جرّب ورقة 10 × 15 سم، عدّل الأسماء، واحفظ PDF جاهز بالمقاس نفسه.</p>
    <a href="{{ route('admin.print-studio.create') }}" class="font-bold underline underline-offset-4">افتح قالب التجربة ←</a>
</div>
<form method="GET" class="flex gap-2 mb-5">
    <label for="project-search" class="sr-only">ابحث باسم العميل أو السجل أو الهاتف</label>
    <input id="project-search" type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="اسم العميل، السجل أو الهاتف" class="w-full max-w-lg rounded-xl border-slate-300">
    <button class="bg-slate-800 text-white px-5 rounded-xl font-bold">بحث</button>
</form>
<div class="bg-white border border-slate-200 rounded-2xl overflow-hidden">
    @forelse($projects as $project)
        <article class="p-5 border-b border-slate-100 last:border-0 flex flex-wrap items-center justify-between gap-4">
            <div class="min-w-0"><a href="{{ route('admin.print-studio.edit', $project) }}" class="text-lg font-bold text-violet-800 break-words">{{ $project->title }}</a>
                <p class="text-sm text-slate-600 mt-1">{{ $project->client_name ?: 'بدون اسم عميل' }} @if($project->client_phone) · <bdi>{{ $project->client_phone }}</bdi>@endif</p>
                <p class="text-xs text-slate-500 mt-2"><bdi>{{ $project->document['width_cm'] }} × {{ $project->document['height_cm'] }}</bdi> سم · نسخة {{ $project->version }} · {{ $project->updated_at->format('Y-m-d H:i') }}</p>
            </div>
            <div class="flex gap-2"><a href="{{ route('admin.print-studio.edit', $project) }}" class="bg-violet-50 text-violet-800 font-bold rounded-lg px-4 py-3">فتح وتصدير PDF</a>
                <form action="{{ route('admin.print-studio.duplicate', $project) }}" method="POST">@csrf<button class="border border-slate-200 rounded-lg px-4 py-3">نسخة لعميل جديد</button></form>
            </div>
        </article>
    @empty
        <div class="text-center p-10"><h2 class="text-xl font-bold">أول سجل يبدأ من هنا</h2><p class="text-slate-500 mt-2 mb-5">نسختك هتتحفظ بكل النصوص والمقاس، وتقدر ترجع لها وتطبعها تاني.</p><a href="{{ route('admin.print-studio.create') }}" class="inline-block bg-violet-700 text-white px-6 py-3 rounded-xl font-bold">جرّب المحرر</a></div>
    @endforelse
</div>
<div class="mt-5">{{ $projects->links() }}</div>
@endsection
