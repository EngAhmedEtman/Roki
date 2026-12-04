<?php

return [
    'الرئيسية' => [['admin.dashboard', 'dashboard.view', 'الرئيسية', 'layout-dashboard']],
    'المبيعات' => [['admin.orders.index', 'orders.view', 'الطلبات', 'clipboard-list'], ['admin.customers', 'customers.view', 'العملاء', 'users'], ['admin.courier', 'courier.view', 'تحصيلات أراميكس', 'truck']],
    'المالية' => [['admin.treasury', 'accounts.view', 'الخزنة والحسابات', 'wallet'], ['admin.transactions', 'transactions.view', 'الحركات', 'list'], ['admin.expenses', 'expenses.create', 'المصروفات', 'arrow-up-right'], ['admin.income', 'income.create', 'إيرادات أخرى', 'arrow-down-left'], ['admin.partners', 'partners.view', 'الشركاء', 'handshake'], ['admin.employees', 'employees.view', 'الموظفون والرواتب', 'contact'], ['admin.suppliers', 'suppliers.view', 'الموردون', 'store']],
    'المخزون' => [['admin.products', 'inventory.view', 'المنتجات', 'package'], ['admin.purchases', 'inventory.purchase', 'المشتريات', 'shopping-cart'], ['admin.stock', 'inventory.transfer', 'الحركة والجرد', 'boxes'], ['admin.custody', 'custody.manage', 'العهد', 'briefcase'], ['admin.my-custody', 'custody.own', 'عهدتي', 'briefcase']],
    'التقارير' => [['admin.reports.daily', 'reports.daily', 'التقرير اليومي', 'calendar'], ['admin.reports.monthly', 'reports.profit', 'الأرباح والخسائر', 'chart-column'], ['admin.reports.partners', 'reports.partners', 'الشركاء', 'chart-no-axes-combined'], ['admin.reports.courier', 'courier.view', 'أراميكس', 'truck'], ['admin.reports.inventory', 'inventory.view_costs', 'المخزون', 'boxes']],
    'الموقع' => [['admin.designs.index', 'site.designs', 'التصميمات', 'image'], ['admin.messages.index', 'site.messages', 'الرسائل', 'mail'], ['admin.print-studio.index', 'site.print_studio', 'استوديو الطباعة', 'printer'], ['admin.analytics', 'site.analytics', 'تحليلات الموقع', 'chart-line']],
    'الإدارة' => [['admin.users.index', 'users.manage', 'المستخدمون', 'users'], ['admin.roles.index', 'users.manage', 'الأدوار', 'shield'], ['admin.activity', 'audit.view', 'سجل النشاط', 'history'], ['admin.periods', 'periods.lock', 'قفل الشهور', 'lock'], ['admin.settings', 'settings.manage', 'الإعدادات', 'settings']],
];
