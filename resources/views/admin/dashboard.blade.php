@extends('layouts.admin')

@section('breadcrumbs')
    <a href="{{ route('admin.dashboard') }}" class="text-slate-400 hover:text-blue-600 transition-colors">الرئيسية</a>
    <i data-lucide="chevron-left" class="w-4 h-4 text-slate-300"></i>
    <span class="text-slate-800">لوحة المعلومات</span>
@endsection

@section('content')
<div class="mb-8">
    <h1 class="text-2xl font-bold text-slate-800">{{ __('messages.dashboard') }}</h1>
    <p class="text-slate-500">{{ __('messages.site_overview') }}</p>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
    <div class="bg-white rounded-2xl shadow-xl shadow-slate-200/40 p-6 border border-slate-100 flex items-center gap-5 relative overflow-hidden group hover:-translate-y-1 transition-all duration-300">
        <div class="absolute inset-0 bg-gradient-to-br from-blue-500/5 to-transparent opacity-0 group-hover:opacity-100 transition-opacity"></div>
        <div class="w-14 h-14 bg-gradient-to-br from-blue-500 to-indigo-600 text-white rounded-2xl flex items-center justify-center relative shadow-lg shadow-blue-500/30">
            <i data-lucide="image" class="w-7 h-7"></i>
            <span class="absolute -top-1.5 -right-1.5 flex h-4 w-4">
              <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-blue-400 opacity-75"></span>
              <span class="relative inline-flex rounded-full h-4 w-4 bg-blue-500 border-2 border-white"></span>
            </span>
        </div>
        <div class="relative z-10">
            <p class="text-sm text-slate-500 font-semibold mb-1">{{ __('messages.active_designs') }}</p>
            <h3 class="text-3xl font-black text-slate-800">{{ $activeDesignsCount }} <span class="text-sm font-medium text-slate-400 ml-1">من {{ $designsCount }}</span></h3>
        </div>
    </div>

    <div class="bg-white rounded-2xl shadow-xl shadow-slate-200/40 p-6 border border-slate-100 flex items-center gap-5 relative overflow-hidden group hover:-translate-y-1 transition-all duration-300">
        <div class="absolute inset-0 bg-gradient-to-br from-emerald-500/5 to-transparent opacity-0 group-hover:opacity-100 transition-opacity"></div>
        <div class="w-14 h-14 bg-gradient-to-br from-emerald-400 to-emerald-600 text-white rounded-2xl flex items-center justify-center relative shadow-lg shadow-emerald-500/30">
            <i data-lucide="users" class="w-7 h-7"></i>
            <span class="absolute -top-1.5 -right-1.5 flex h-4 w-4">
              <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
              <span class="relative inline-flex rounded-full h-4 w-4 bg-emerald-500 border-2 border-white"></span>
            </span>
        </div>
        <div class="relative z-10">
            <p class="text-sm text-slate-500 font-semibold mb-1">{{ __('messages.active_visitors') }}</p>
            <h3 class="text-3xl font-black text-slate-800">{{ $activeUsers }}</h3>
        </div>
    </div>

    <div class="bg-white rounded-2xl shadow-xl shadow-slate-200/40 p-6 border border-slate-100 flex items-center gap-5 relative overflow-hidden group hover:-translate-y-1 transition-all duration-300">
        <div class="absolute inset-0 bg-gradient-to-br from-amber-500/5 to-transparent opacity-0 group-hover:opacity-100 transition-opacity"></div>
        <div class="w-14 h-14 bg-gradient-to-br from-amber-400 to-orange-500 text-white rounded-2xl flex items-center justify-center relative shadow-lg shadow-amber-500/30">
            <i data-lucide="eye" class="w-7 h-7"></i>
        </div>
        <div class="relative z-10">
            <p class="text-sm text-slate-500 font-semibold mb-1">{{ __('messages.total_views') }}</p>
            <h3 class="text-3xl font-black text-slate-800">{{ collect($topDesigns)->sum('views') }}</h3>
        </div>
    </div>
</div>

<!-- Analytics Details -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">

    <!-- Top Designs -->
    <div class="bg-white rounded-2xl shadow-xl shadow-slate-200/40 border border-slate-100 overflow-hidden hover:shadow-2xl hover:shadow-slate-200/50 transition-all duration-300">
        <div class="px-6 py-5 border-b border-slate-100 flex items-center gap-3 bg-slate-50/50">
            <div class="p-2 bg-orange-100 text-orange-600 rounded-lg">
                <i data-lucide="trending-up" class="w-5 h-5"></i>
            </div>
            <h2 class="font-bold text-slate-800 text-lg">{{ __('messages.top_designs') }}</h2>
        </div>
        <div class="p-0">
            <table class="w-full text-center border-collapse whitespace-nowrap">
                <thead>
                    <tr>
                        <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center">{{ __('messages.design') ?? 'التصميم' }}</th>
                        <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center w-32">{{ __('messages.views') ?? 'المشاهدات' }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($topDesigns as $td)
                    <tr class="hover:bg-slate-50/60 transition-colors group">
                        <td class="px-4 py-2.5 text-[0.8rem] font-bold text-slate-800 border-b border-slate-50 align-middle text-center group-hover:text-blue-600 transition-colors">{{ $td->title }}</td>
                        <td class="px-4 py-2.5 text-[0.8rem] border-b border-slate-50 align-middle text-center"><span class="text-orange-500 font-bold bg-orange-50/30 px-2.5 py-0.5 rounded text-[0.7rem]">{{ $td->views }}</span></td>
                    </tr>
                    @empty
                    <tr><td colspan="2" class="px-4 py-10 text-center text-slate-400 border-b border-slate-50"><span class="text-[0.8rem]">{{ __('messages.no_data') }}</span></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Top Sections -->
    <div class="bg-white rounded-2xl shadow-xl shadow-slate-200/40 border border-slate-100 overflow-hidden hover:shadow-2xl hover:shadow-slate-200/50 transition-all duration-300">
        <div class="px-6 py-5 border-b border-slate-100 flex items-center gap-3 bg-slate-50/50">
            <div class="p-2 bg-blue-100 text-blue-600 rounded-lg">
                <i data-lucide="mouse-pointer-click" class="w-5 h-5"></i>
            </div>
            <h2 class="font-bold text-slate-800 text-lg">{{ __('messages.top_sections') }}</h2>
        </div>
        <div class="p-0">
            <table class="w-full text-center border-collapse whitespace-nowrap">
                <thead>
                    <tr>
                        <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center">{{ __('messages.section') ?? 'القسم' }}</th>
                        <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center w-32">{{ __('messages.visits') ?? 'الزيارات' }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($topSections as $ts)
                    <tr class="hover:bg-slate-50/60 transition-colors group">
                        <td class="px-4 py-2.5 text-[0.8rem] font-bold text-slate-800 border-b border-slate-50 align-middle text-center group-hover:text-blue-600 transition-colors" dir="ltr">{{ $ts->value }}</td>
                        <td class="px-4 py-2.5 text-[0.8rem] border-b border-slate-50 align-middle text-center"><span class="text-blue-600 font-bold bg-blue-50/30 px-2.5 py-0.5 rounded text-[0.7rem]">{{ $ts->total }}</span></td>
                    </tr>
                    @empty
                    <tr><td colspan="2" class="px-4 py-10 text-center text-slate-400 border-b border-slate-50"><span class="text-[0.8rem]">{{ __('messages.no_data') }}</span></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="bg-white rounded-2xl shadow-xl shadow-slate-200/40 border border-slate-100 overflow-hidden hover:shadow-2xl hover:shadow-slate-200/50 transition-all duration-300">
    <div class="px-6 py-5 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
        <div class="flex items-center gap-3">
            <div class="p-2 bg-indigo-100 text-indigo-600 rounded-lg">
                <i data-lucide="mail" class="w-5 h-5"></i>
            </div>
            <h2 class="font-bold text-slate-800 text-lg">{{ __('messages.recent_messages') }}</h2>
        </div>
        <a href="{{ route('admin.messages.index') }}" class="text-sm text-indigo-600 hover:text-indigo-800 font-bold hover:underline transition-all">{{ __('messages.view_all') }}</a>
    </div>
    <div class="p-0 overflow-x-auto rounded-xl border border-slate-100 bg-white">
        <table class="w-full text-center border-collapse whitespace-nowrap">
            <thead>
                <tr>
                    <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center">{{ __('messages.name') ?? 'الاسم' }}</th>
                    <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center">{{ __('messages.occasion') ?? 'المناسبة' }}</th>
                    <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center">{{ __('messages.date') ?? 'التاريخ' }}</th>
                    <th class="px-4 py-3 text-[0.75rem] font-bold text-slate-500 bg-slate-50 border-b border-slate-100 uppercase tracking-wide align-middle text-center">{{ __('messages.status') ?? 'الحالة' }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentMessages as $msg)
                <tr class="hover:bg-slate-50/60 transition-colors {{ !$msg->is_read ? 'bg-amber-50/30' : '' }} group">
                    <td class="px-4 py-2.5 text-[0.8rem] font-bold text-slate-800 border-b border-slate-50 align-middle text-center">{{ $msg->name }}</td>
                    <td class="px-4 py-2.5 text-[0.8rem] font-medium text-slate-600 border-b border-slate-50 align-middle text-center">{{ $msg->occasion ?? '-' }}</td>
                    <td class="px-4 py-2.5 text-[0.8rem] font-medium text-slate-500 border-b border-slate-50 align-middle text-center" dir="ltr">{{ $msg->created_at->format('Y-m-d') }}</td>
                    <td class="px-4 py-2.5 text-[0.8rem] border-b border-slate-50 align-middle text-center">
                        @if($msg->is_read)
                            <span class="inline-flex items-center justify-center bg-emerald-50 text-emerald-600 border border-emerald-100 px-2.5 py-0.5 rounded text-[0.7rem] font-bold">{{ __('messages.status_read') }}</span>
                        @else
                            <span class="inline-flex items-center justify-center bg-rose-50 text-rose-600 border border-rose-100 px-2.5 py-0.5 rounded text-[0.7rem] font-bold">{{ __('messages.status_new') }}</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" class="px-4 py-10 text-center text-slate-400 border-b border-slate-50">
                        <i data-lucide="inbox" class="w-10 h-10 mx-auto text-slate-300 mb-2"></i>
                        <span class="text-[0.8rem]">{{ __('messages.no_messages') }}</span>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
