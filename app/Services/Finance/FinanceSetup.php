<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\LedgerCategory;
use App\Services\StaffSetup;

class FinanceSetup
{
    public function run(): void
    {
        app(StaffSetup::class)->roles();
        foreach (['ads' => 'إعلانات', 'shipping' => 'شحن', 'printing' => 'طباعة', 'courier_fee' => 'عمولة تحويل أراميكس', 'transfer_fee' => 'عمولات تحويل', 'salaries' => 'رواتب', 'transport' => 'مواصلات وتوصيل', 'packaging_misc' => 'تغليف متنوع', 'tools' => 'أدوات ومعدات', 'custody_shortage' => 'عجز عهدة', 'commissions' => 'عمولات الموظفين', 'expense_other' => 'أخرى'] as $key => $name) {
            LedgerCategory::firstOrCreate(['key' => $key], ['kind' => 'expense', 'name' => $name, 'is_system' => true]);
        }
        foreach (['design_sale' => 'بيع تصميم', 'stamp_sale' => 'بيع بصمة', 'forfeited_deposit' => 'عربون غير مسترد', 'custody_surplus' => 'زيادة عهدة', 'courier_surplus' => 'فرق تحويل أراميكس', 'income_other' => 'أخرى'] as $key => $name) {
            LedgerCategory::firstOrCreate(['key' => $key], ['kind' => 'income', 'name' => $name, 'is_system' => true]);
        }
        Account::firstOrCreate(['type' => 'courier', 'identifier' => 'aramex'], ['name' => 'أراميكس']);
    }
}
