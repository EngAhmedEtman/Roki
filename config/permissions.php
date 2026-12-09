<?php

$groups = [
    'الرئيسية' => ['dashboard.view' => 'دخول الرئيسية', 'dashboard.finance' => 'ملخص المالية'],
    'الحسابات المبسطة' => ['simple_accounts.manage' => 'عرض وإدارة الحسابات المبسطة المستقلة'],
    'الستوك اليدوي' => ['manual_stock.manage' => 'عرض وإدارة الستوك اليدوي المستقل'],
    'العهد المستقلة' => ['independent_custody.manage' => 'عرض وإدارة العهد المستقلة'],
    'الأوردرات البسيطة' => ['simple_orders.view' => 'عرض الأوردرات البسيطة', 'simple_orders.create' => 'تسجيل أوردر بسيط', 'simple_orders.status' => 'تحديث حالة الأوردر البسيط', 'simple_orders.manage' => 'الإدارة الكاملة والتعديل وإضافة الأصناف'],
    'الطلبات' => ['orders.view' => 'عرض الطلبات', 'orders.view_all' => 'يشوف كل الطلبات (مش طلباته بس)', 'orders.create' => 'إنشاء طلب', 'orders.edit' => 'تعديل طلب', 'orders.status' => 'تغيير الحالة', 'orders.archive' => 'أرشفة', 'orders.view_costs' => 'عرض التكلفة والربح', 'orders.edit_costs' => 'تسجيل وتعديل تكلفة الطلب (للمالك)', 'orders.payments' => 'تسجيل دفعة', 'orders.revert_delivery' => 'عكس التسليم', 'customers.view' => 'العملاء'],
    'أراميكس' => ['courier.view' => 'عرض التحصيلات', 'courier.settle' => 'تسجيل تسوية', 'courier.reverse' => 'عكس تسوية'],
    'المالية' => ['accounts.view' => 'الحسابات والأرصدة', 'accounts.manage' => 'إدارة الحسابات', 'transactions.view' => 'الحركات', 'transactions.reverse' => 'عكس وتعديل', 'expenses.create' => 'مصروف', 'income.create' => 'إيراد آخر', 'transfers.create' => 'تحويل', 'partners.view' => 'عرض الشركاء', 'partners.manage' => 'إدارة الشركاء', 'employees.view' => 'الموظفون', 'employees.manage' => 'إدارة الموظفين', 'salaries.pay' => 'الرواتب والسلف'],
    'المخزون' => ['inventory.view' => 'عرض المخزون', 'inventory.view_costs' => 'تكلفة المخزون', 'inventory.manage' => 'المنتجات والقوالب', 'inventory.purchase' => 'المشتريات', 'inventory.transfer' => 'التحويل', 'inventory.adjust' => 'الجرد', 'suppliers.view' => 'الموردون', 'suppliers.pay' => 'دفع للمورد', 'custody.own' => 'عهدتي', 'custody.manage' => 'إدارة العهد', 'custody.approve' => 'اعتماد الجرد'],
    'التقارير' => ['reports.view' => 'صفحة التقارير', 'reports.daily' => 'اليومي', 'reports.profit' => 'الأرباح والخسائر', 'reports.partners' => 'تقارير الشركاء', 'reports.export' => 'تصدير', 'periods.lock' => 'قفل شهر', 'periods.unlock' => 'فتح شهر'],
    'الموقع' => ['site.designs' => 'التصميمات', 'site.messages' => 'الرسائل', 'site.print_studio' => 'استوديو الطباعة', 'site.analytics' => 'التحليلات'],
    'الإدارة' => ['settings.manage' => 'الإعدادات', 'users.manage' => 'المستخدمون والأدوار', 'audit.view' => 'سجل النشاط'],
];

return ['groups' => $groups, 'all' => array_merge(...array_map('array_keys', array_values($groups)))];
