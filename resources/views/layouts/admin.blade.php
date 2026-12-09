<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#4f46e5">
    <meta name="user-id" content="{{ auth()->id() }}">
    <link rel="manifest" href="/manifest.webmanifest">
    <title>@hasSection('title')@yield('title') | @endif Roki — إدارة الأعمال</title>
    @include('partials.brand-icons')
    @vite(['resources/css/app.css', 'resources/css/admin.css', 'resources/js/admin.js'])
    @livewireStyles
    @stack('styles')
</head>
@php $user = auth()->user(); @endphp
<body class="admin-body">
    <a href="#main-content" class="sr-only focus:not-sr-only">تخطي إلى المحتوى</a>

    <div class="toasts" id="toasts" aria-live="polite">
        @if(session('success'))
            <div class="toast toast--success" role="status" data-autohide><i data-lucide="circle-check"></i><div>{{ session('success') }}</div><button type="button" data-toast-close aria-label="إغلاق">×</button></div>
        @endif
        @if(session('error'))
            <div class="toast toast--error" role="alert"><i data-lucide="circle-alert"></i><div>{{ session('error') }}</div><button type="button" data-toast-close aria-label="إغلاق">×</button></div>
        @endif
        @if($errors->any() && ! old('_modal'))
            <div class="toast toast--error" role="alert"><i data-lucide="circle-alert"></i><div><strong>راجع البيانات:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div><button type="button" data-toast-close aria-label="إغلاق">×</button></div>
        @endif
    </div>

    @persist('admin-backdrop')<div class="app-backdrop" id="sidebar-backdrop" hidden></div>@endpersist
    @persist('admin-sidebar')
    <aside class="app-sidebar" id="admin-sidebar" aria-label="القائمة الرئيسية">
        <div class="app-sidebar__brand">
            <img src="{{ route('brand.logo') }}" alt="" width="36" height="36">
            <div><strong>Roki</strong><small>إدارة الأعمال</small></div>
            <button type="button" class="btn btn-ghost btn-icon btn-sm app-sidebar__close" id="sidebar-close" aria-label="إغلاق القائمة"><i data-lucide="x"></i></button>
        </div>
        <nav class="app-nav">@include('admin.partials.navigation')</nav>
        <div class="app-sidebar__footer">
            <span class="app-avatar" aria-hidden="true">{{ mb_substr($user->name, 0, 1) }}</span>
            <div class="app-sidebar__user"><strong>{{ $user->name }}</strong><small>{{ $user->role?->name ?? 'بدون دور' }}</small></div>
            <form method="post" action="{{ route('logout') }}">@csrf
                <button class="btn btn-ghost btn-icon btn-sm" title="تسجيل الخروج" aria-label="تسجيل الخروج"><i data-lucide="log-out"></i></button>
            </form>
        </div>
    </aside>
    @endpersist

    <div class="app-main">
        @persist('admin-topbar')<header class="app-topbar">
            <button type="button" class="btn btn-outline btn-icon app-topbar__menu" id="sidebar-open" aria-label="فتح القائمة" aria-controls="admin-sidebar" aria-expanded="false"><i data-lucide="menu"></i></button>
            @can('orders.view')
                <form action="{{ route('admin.orders.index') }}" class="app-search" role="search">
                    <i data-lucide="search" aria-hidden="true"></i>
                    <label class="sr-only" for="global-search">بحث برقم الطلب أو الهاتف أو العميل</label>
                    <input id="global-search" name="q" placeholder="ابحث برقم الطلب أو الهاتف أو كود أراميكس…" autocomplete="off" aria-controls="search-results">
                    <div class="app-search__results" id="search-results"></div>
                </form>
            @endcan
            <div class="app-topbar__actions">
                <button type="button" class="btn btn-primary" data-modal-open="quick-add" aria-label="إضافة سريعة"><i data-lucide="plus"></i><span class="hidden sm:inline">إضافة سريعة</span></button>
                <div class="app-topbar__user flex items-center gap-2">
                    <span class="app-avatar" aria-hidden="true">{{ mb_substr($user->name, 0, 1) }}</span>
                    <div class="text-xs leading-tight"><strong class="block text-slate-800">{{ $user->name }}</strong><span class="text-slate-500">{{ $user->role?->name }}</span></div>
                </div>
            </div>
        </header>@endpersist

        <main class="app-content" id="main-content">
            @yield('content')
        </main>
    </div>

    @persist('admin-bottom-nav')<nav class="app-bottom-nav" aria-label="التنقل السريع">
        @can('dashboard.view')<a href="{{ route('admin.dashboard') }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif><i data-lucide="house"></i>الرئيسية</a>@endcan
        @can('orders.view')<a href="{{ route('admin.orders.index') }}" @if(request()->routeIs('admin.orders.*')) aria-current="page" @endif><i data-lucide="clipboard-list"></i>الطلبات</a>@endcan
        <button type="button" class="is-add" data-modal-open="quick-add" aria-label="إضافة سريعة"><span><i data-lucide="plus"></i></span></button>
        @can('accounts.view')<a href="{{ route('admin.treasury') }}" @if(request()->routeIs('admin.treasury', 'admin.accounts.*')) aria-current="page" @endif><i data-lucide="wallet"></i>الخزنة</a>@elsecan('custody.own')<a href="{{ route('admin.my-custody') }}"><i data-lucide="briefcase"></i>عهدتي</a>@endcan
        <button type="button" id="mobile-more"><i data-lucide="menu"></i>المزيد</button>
    </nav>@endpersist

    <x-ui.modal id="quick-add" title="إضافة سريعة" description="اختار العملية اللي عايز تسجلها" size="sm">
        <div class="quick-grid">
            @hasSection('quick-add')
                @yield('quick-add')
            @else
            @can('orders.create')<a href="{{ route('admin.orders.create') }}"><span class="icon-tile"><i data-lucide="clipboard-plus"></i></span>طلب جديد</a>@endcan
            @can('expenses.create')<a href="{{ route('admin.expenses', ['new' => 1]) }}"><span class="icon-tile tone-danger"><i data-lucide="receipt"></i></span>مصروف</a>@endcan
            @can('income.create')<a href="{{ route('admin.income', ['new' => 1]) }}"><span class="icon-tile tone-success"><i data-lucide="hand-coins"></i></span>إيراد آخر</a>@endcan
            @can('transfers.create')<a href="{{ route('admin.transfers', ['new' => 1]) }}"><span class="icon-tile tone-info"><i data-lucide="arrow-left-right"></i></span>تحويل</a>@endcan
            @can('inventory.purchase')<a href="{{ route('admin.purchases.create') }}"><span class="icon-tile tone-violet"><i data-lucide="shopping-cart"></i></span>فاتورة شراء</a>@endcan
            @can('courier.settle')<a href="{{ route('admin.courier') }}"><span class="icon-tile tone-warning"><i data-lucide="truck"></i></span>تحويل أراميكس</a>@endcan
            @can('custody.own')<a href="{{ route('admin.my-custody', ['new' => 'expense']) }}"><span class="icon-tile tone-danger"><i data-lucide="receipt"></i></span>مصروف من عهدتي</a>@endcan
            @endif
        </div>
    </x-ui.modal>

    @stack('modals')

    <script>
        window.__reopenModal = @json(old('_modal') ?? session('reopen_modal'));
        window.__reopenAction = @json(old('_action'));
    </script>
    @livewireScripts
    @stack('scripts')
</body>
</html>
