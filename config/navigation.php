<?php

// [route, ability, label, icon, active route pattern]
return [
    '' => [
        ['admin.dashboard', 'dashboard.view', 'الرئيسية', 'layout-dashboard', 'admin.dashboard'],
    ],
    'المبيعات' => [
        ['admin.orders.index', 'orders.view', 'الطلبات', 'clipboard-list', 'admin.orders.*'],
        ['admin.customers', 'customers.view', 'العملاء', 'users', 'admin.customers*'],
        ['admin.courier', 'courier.view', 'تحصيلات أراميكس', 'truck', 'admin.courier*'],
    ],
    'المالية' => [
        ['admin.treasury', 'accounts.view', 'الخزنة والحسابات', 'wallet', 'admin.treasury|admin.accounts.*'],
        ['admin.expenses', 'expenses.create', 'المصروفات', 'receipt', 'admin.expenses'],
        ['admin.income', 'income.create', 'إيرادات أخرى', 'hand-coins', 'admin.income'],
        ['admin.transfers', 'transfers.create', 'التحويلات', 'arrow-left-right', 'admin.transfers'],
        ['admin.transactions', 'transactions.view', 'سجل الحركات', 'list', 'admin.transactions'],
        ['admin.partners', 'partners.view', 'الشركاء', 'handshake', 'admin.partners'],
        ['admin.employees', 'employees.view', 'الموظفون والرواتب', 'id-card', 'admin.employees'],
    ],
    'المخزون والمشتريات' => [
        ['admin.products', 'inventory.view', 'المنتجات', 'package', 'admin.products*|admin.packaging*'],
        ['admin.purchases', 'inventory.purchase', 'المشتريات', 'shopping-cart', 'admin.purchases*'],
        ['admin.suppliers', 'suppliers.view', 'الموردون', 'store', 'admin.suppliers*'],
        ['admin.stock', 'inventory.transfer', 'حركة المخزون والجرد', 'boxes', 'admin.stock*'],
        ['admin.custody', 'custody.manage', 'عهد الموظفين', 'briefcase', 'admin.custody'],
        ['admin.my-custody', 'custody.own', 'عهدتي', 'briefcase', 'admin.my-custody'],
    ],
    'التقارير' => [
        ['admin.reports.daily', 'reports.daily', 'التقرير اليومي', 'calendar-days', 'admin.reports.daily'],
        ['admin.reports.monthly', 'reports.profit', 'الأرباح والخسائر', 'chart-column', 'admin.reports.monthly'],
        ['admin.reports.partners', 'reports.partners', 'تقرير الشركاء', 'chart-pie', 'admin.reports.partners'],
        ['admin.reports.courier', 'courier.view', 'تقرير أراميكس', 'truck', 'admin.reports.courier'],
        ['admin.reports.inventory', 'inventory.view_costs', 'تقرير المخزون', 'warehouse', 'admin.reports.inventory'],
    ],
    'الموقع' => [
        ['admin.designs.index', 'site.designs', 'التصميمات', 'image', 'admin.designs.*'],
        ['admin.messages.index', 'site.messages', 'الرسائل', 'mail', 'admin.messages.*'],
        ['admin.print-studio.index', 'site.print_studio', 'استوديو الطباعة', 'printer', 'admin.print-studio.*'],
        ['admin.analytics', 'site.analytics', 'تحليلات الموقع', 'chart-line', 'admin.analytics*'],
    ],
    'الإدارة' => [
        ['admin.users.index', 'users.manage', 'المستخدمون', 'user-cog', 'admin.users.*'],
        ['admin.roles.index', 'users.manage', 'الأدوار والصلاحيات', 'shield-check', 'admin.roles.*'],
        ['admin.activity', 'audit.view', 'سجل النشاط', 'history', 'admin.activity'],
        ['admin.periods', 'periods.lock', 'قفل الشهور', 'lock', 'admin.periods'],
        ['admin.settings', 'settings.manage', 'الإعدادات', 'settings', 'admin.settings*'],
    ],
];
