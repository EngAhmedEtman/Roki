<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>لوحة التحكم | Designs</title>
    @include('partials.brand-icons')
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    @vite('resources/css/app.css')
    @livewireStyles
    <style>
        body { font-family: 'Cairo', sans-serif; background-color: #f1f5f9; }
        [x-cloak] { display: none !important; }
        :focus-visible { outline: 3px solid #6366f1; outline-offset: 3px; }
        @media (max-width: 767px) {
            main header { padding-inline: 16px !important; }
            main > div { padding: 16px !important; }
            button, input, select, textarea { min-height: 44px; }
            input, select, textarea { font-size: 16px !important; }
            #toast-container { right: 12px; left: 12px; min-width: 0; max-width: none; }
            table td a, table td button { min-width: 40px; min-height: 44px; }
        }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation: none !important; transition: none !important; } }

        /* Toast Notification */
        #toast-container {
            position: fixed;
            top: 1.5rem;
            right: 1.5rem;
            z-index: 9999;
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            min-width: 320px;
            max-width: 90vw;
            pointer-events: none;
        }
        .toast {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem 1.25rem;
            border-radius: 0.75rem;
            background: white;
            box-shadow: 0 8px 30px rgba(0,0,0,0.12), 0 2px 8px rgba(0,0,0,0.08);
            font-size: 0.9rem;
            font-weight: 600;
            pointer-events: all;
            animation: slideDown 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            border-right: 4px solid;
        }
        .toast.success  { border-color: #22c55e; color: #166534; background: #f0fdf4; }
        .toast.error    { border-color: #ef4444; color: #991b1b; background: #fef2f2; }
        .toast.warning  { border-color: #f59e0b; color: #92400e; background: #fffbeb; }
        .toast.info     { border-color: #3b82f6; color: #1e40af; background: #eff6ff; }
        .toast-icon { flex-shrink: 0; width: 1.25rem; height: 1.25rem; }
        .toast-close { margin-right: auto; cursor: pointer; opacity: 0.5; hover: opacity-100; margin-left: 1rem; flex-shrink: 0; }
        .toast.dismissing {
            animation: slideUp 0.3s ease-in forwards;
        }
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-20px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        @keyframes slideUp {
            from { opacity: 1; transform: translateY(0); }
            to   { opacity: 0; transform: translateY(-20px); }
        }

        /* Field error style */
        .field-error {
            font-size: 0.78rem;
            color: #dc2626;
            margin-top: 0.35rem;
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }
        input.has-error, textarea.has-error, select.has-error {
            border-color: #fca5a5 !important;
            background-color: #fff5f5 !important;
        }
    </style>
</head>
<body class="text-slate-800 antialiased flex h-screen overflow-hidden">

    <!-- Toast Notification Container -->
    <div id="toast-container"></div>

    <!-- Hidden fields for PHP-side flash messages (picked up by JS) -->
    @if(session('success'))
        <div id="flash-success" data-message="{{ session('success') }}" class="hidden"></div>
    @endif
    @if(session('error'))
        <div id="flash-error" data-message="{{ session('error') }}" class="hidden"></div>
    @endif
    @if($errors->any())
        @foreach($errors->all() as $error)
            <div class="flash-validation-item hidden" data-message="{{ $error }}"></div>
        @endforeach
    @endif

    <!-- Sidebar -->
    <button id="sidebar-backdrop" class="hidden fixed inset-0 z-40 bg-slate-950/60 md:hidden" aria-label="إغلاق القائمة" tabindex="-1"></button>
    <aside id="admin-sidebar" class="w-64 bg-slate-900/95 backdrop-blur-xl border-l border-slate-800 text-white flex flex-col hidden md:flex flex-shrink-0 fixed inset-y-0 right-0 z-50 md:relative">
        <!-- Glow effect behind sidebar -->
        <div class="absolute inset-0 bg-gradient-to-b from-indigo-500/10 to-transparent pointer-events-none"></div>

        <div class="h-16 flex items-center justify-center border-b border-slate-800/50 px-4 relative z-10">
            <a href="{{ route('home') }}" class="text-lg font-bold text-white">Roki Admin</a>
            <button id="sidebar-close" type="button" class="md:hidden mr-auto p-2 text-white" aria-label="إغلاق القائمة">×</button>
        </div>
        <nav class="flex-1 px-4 py-6 space-y-2 relative z-10">
            <a href="{{ route('admin.orders.index') }}" class="flex items-center gap-3 px-4 py-3 rounded-xl {{ request()->routeIs('admin.orders.*') ? 'bg-indigo-600 text-white' : 'text-slate-400 hover:text-white hover:bg-slate-800' }}"><i data-lucide="clipboard-list" class="w-5 h-5"></i>الطلبات</a>
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3 px-4 py-3 rounded-xl transition-all duration-300 {{ request()->routeIs('admin.dashboard') ? 'bg-gradient-to-r from-blue-600 to-indigo-600 text-white shadow-lg shadow-blue-500/30' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                <i data-lucide="layout-dashboard" class="w-5 h-5 transition-transform duration-300 {{ request()->routeIs('admin.dashboard') ? 'scale-110' : '' }}"></i>
                الرئيسية
            </a>
            <a href="{{ route('admin.designs.index') }}" class="flex items-center gap-3 px-4 py-3 rounded-xl transition-all duration-300 {{ request()->routeIs('admin.designs.*') ? 'bg-gradient-to-r from-blue-600 to-indigo-600 text-white shadow-lg shadow-blue-500/30' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                <i data-lucide="image" class="w-5 h-5 transition-transform duration-300 {{ request()->routeIs('admin.designs.*') ? 'scale-110' : '' }}"></i>
                التصميمات
            </a>
            <a href="{{ route('admin.messages.index') }}" class="flex items-center gap-3 px-4 py-3 rounded-xl transition-all duration-300 relative {{ request()->routeIs('admin.messages.*') ? 'bg-gradient-to-r from-blue-600 to-indigo-600 text-white shadow-lg shadow-blue-500/30' : 'text-slate-400 hover:text-white hover:bg-slate-800/50' }}">
                <i data-lucide="mail" class="w-5 h-5 transition-transform duration-300 {{ request()->routeIs('admin.messages.*') ? 'scale-110' : '' }}"></i>
                الرسائل
                @php
                    $unread = \App\Models\ContactMessage::where('is_read', false)->count();
                @endphp
                @if($unread > 0)
                    <span class="absolute left-4 top-1/2 -translate-y-1/2 bg-rose-500 text-white text-[10px] font-bold rounded-full w-5 h-5 flex items-center justify-center shadow-sm">{{ $unread }}</span>
                @endif
            </a>
            <a href="{{ route('admin.print-studio.index') }}" class="flex items-center gap-3 px-4 py-3 rounded-xl {{ request()->routeIs('admin.print-studio.*') ? 'bg-indigo-600 text-white' : 'text-slate-400 hover:text-white hover:bg-slate-800' }}"><i data-lucide="printer" class="w-5 h-5"></i>استوديو الطباعة</a>
            <a href="{{ route('admin.settings') }}" class="flex items-center gap-3 px-4 py-3 rounded-xl {{ request()->routeIs('admin.settings*') ? 'bg-indigo-600 text-white' : 'text-slate-400 hover:text-white hover:bg-slate-800' }}"><i data-lucide="settings" class="w-5 h-5"></i>الإعدادات</a>
            <a href="{{ route('home') }}" class="flex items-center gap-3 px-4 py-3 rounded-xl text-slate-400 hover:text-white hover:bg-slate-800"><i data-lucide="external-link" class="w-5 h-5"></i>عرض الموقع</a>
            <div class="border-t border-slate-800/50 pt-4 mt-4 space-y-2">
                <form method="POST" action="{{ route('logout') }}" id="logout-form-sidebar">
                    @csrf
                    <a href="#" onclick="event.preventDefault(); document.getElementById('logout-form-sidebar').submit();" class="flex items-center gap-3 px-4 py-3 rounded-xl text-slate-400 hover:bg-rose-500/10 hover:text-rose-400 transition-all duration-300 text-sm">
                        <i data-lucide="log-out" class="w-4 h-4"></i>
                        تسجيل الخروج
                    </a>
                </form>
            </div>
        </nav>
    </aside>

    <!-- Main Content -->
    <main class="flex-1 flex flex-col h-screen overflow-hidden min-w-0">
        <!-- Header -->
        <header class="h-16 bg-white/80 backdrop-blur-md shadow-sm border-b border-slate-200/50 flex items-center justify-between px-6 z-10 flex-shrink-0">
            <div class="md:hidden flex items-center">
                <button id="sidebar-open" type="button" aria-label="فتح القائمة" aria-controls="admin-sidebar" aria-expanded="false" class="text-slate-500 hover:text-slate-800 p-2 transition-colors">
                    <i data-lucide="menu" class="w-6 h-6"></i>
                </button>
            </div>
            <div class="hidden md:flex items-center gap-2 text-sm font-semibold">
                @hasSection('breadcrumbs')
                    @yield('breadcrumbs')
                @else
                    <a href="{{ route('admin.dashboard') }}" class="text-slate-400 hover:text-blue-600 transition-colors">الرئيسية</a>
                    <i data-lucide="chevron-left" class="w-4 h-4 text-slate-300"></i>
                    <span class="text-slate-800">لوحة المعلومات</span>
                @endif
            </div>
            <div class="flex items-center gap-4">
                <div class="text-left ml-2">
                    <p class="text-sm font-bold text-slate-800 leading-tight">{{ auth()->user()->name }}</p>
                    <p class="text-[11px] font-medium text-slate-400 leading-tight">{{ auth()->user()->email }}</p>
                </div>
                <div class="w-10 h-10 bg-gradient-to-br from-blue-500 to-indigo-600 text-white rounded-xl flex items-center justify-center font-bold text-sm shadow-md shadow-blue-500/20 border border-white">
                    {{ mb_substr(auth()->user()->name, 0, 1) }}
                </div>
            </div>
        </header>

        <!-- Content scrollable -->
        <div class="flex-1 overflow-auto p-6 lg:p-8">
            @yield('content')
        </div>
    </main>

    <script>
        window.lucide?.createIcons();

        // Mobile Sidebar Toggle
        const menuBtn = document.getElementById('sidebar-open');
        const sidebar = document.getElementById('admin-sidebar');
        const backdrop = document.getElementById('sidebar-backdrop');
        function setSidebar(open) {
            sidebar.classList.toggle('hidden', !open);
            backdrop.classList.toggle('hidden', !open);
            menuBtn.setAttribute('aria-expanded', String(open));
            if (open) document.getElementById('sidebar-close').focus();
            else menuBtn.focus();
        }
        menuBtn.addEventListener('click', () => setSidebar(true));
        backdrop.addEventListener('click', () => setSidebar(false));
        document.getElementById('sidebar-close').addEventListener('click', () => setSidebar(false));
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && menuBtn.getAttribute('aria-expanded') === 'true') setSidebar(false); });

        // =====================
        // Toast Notification System
        // =====================
        function showToast(message, type = 'success', duration = 5000) {
            const icons = {
                success: 'check-circle',
                error:   'x-circle',
                warning: 'alert-triangle',
                info:    'info'
            };

            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');
            toast.className = `toast ${type}`;

            toast.innerHTML = `
                <i data-lucide="${icons[type]}" class="toast-icon"></i>
                <span class="flex-1"></span>
                <button class="toast-close" onclick="dismissToast(this.parentElement)">
                    <i data-lucide="x" style="width:16px;height:16px;"></i>
                </button>
            `;

            toast.querySelector('span').textContent = message;
            container.appendChild(toast);
            window.lucide?.createIcons({ nodes: [toast] });

            // Auto dismiss
            if (duration > 0) {
                setTimeout(() => dismissToast(toast), duration);
            }
        }

        function dismissToast(toast) {
            if (!toast || toast.classList.contains('dismissing')) return;
            toast.classList.add('dismissing');
            setTimeout(() => toast.remove(), 300);
        }

        // Show PHP flash messages on page load
        document.addEventListener('DOMContentLoaded', function () {
            const successEl = document.getElementById('flash-success');
            const errorEl   = document.getElementById('flash-error');

            if (successEl) showToast(successEl.dataset.message, 'success');
            if (errorEl)   showToast(errorEl.dataset.message,   'error');

            // Show each validation error separately
            document.querySelectorAll('.flash-validation-item').forEach(el => {
                showToast(el.dataset.message, 'error');
            });
        });

        // Expose globally so views can use it
        window.showToast = showToast;
    </script>
    @livewireScripts
    @stack('scripts')
</body>
</html>
