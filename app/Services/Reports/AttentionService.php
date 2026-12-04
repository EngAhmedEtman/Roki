<?php

namespace App\Services\Reports;

use App\Models\ContactMessage;
use App\Models\CustodyCount;
use App\Models\CustodyRemittance;
use App\Models\CustomerOrder;
use App\Models\Employee;
use App\Models\LedgerTransaction;
use App\Models\PeriodLock;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\CairoDate;
use Carbon\CarbonImmutable;

class AttentionService
{
    public function forUser(User $user): array
    {
        $rows = [];
        $today = CairoDate::today();
        $add = function ($count, $label, $route, array $params = []) use (&$rows) {
            if ($count) {
                $rows[] = ['count' => $count, 'label' => $label, 'url' => route($route, $params)];
            }
        };
        if ($user->can('orders.view')) {
            $q = CustomerOrder::whereDate('delivery_date', '<', $today)->whereNotIn('status', ['delivered', 'completed', 'cancelled']);
            if ($user->restrictToOwnCustody()) {
                $q->forEmployee($user->employee?->id);
            }
            $add($q->count(), 'طلبات متأخرة', 'admin.orders.index');
        }
        if ($user->can('orders.view_costs')) {
            $add(CustomerOrder::missingItemCost()->count(), 'طلبات فيها بنود من غير تكلفة', 'admin.orders.index', ['no_cost' => 1]);
            $add(CustomerOrder::missingCourierCost()->count(), 'طلبات اتشحنت ومتسجلش شحن أراميكس بتاعها', 'admin.orders.index', ['no_courier_cost' => 1]);
        }
        if ($user->can('courier.view')) {
            $days = (int) (Setting::where('key', 'courier_aging_warn_days')->value('value') ?? 5);
            $add(CustomerOrder::where('payment_status', 'with_courier')->whereDate('delivered_on', '<', CarbonImmutable::parse($today)->subDays($days))->count(), 'تحصيلات أراميكس متأخرة', 'admin.courier');
        }
        if ($user->can('inventory.manage')) {
            $count = Product::where('track_stock', true)->whereRaw('min_qty >= (SELECT COALESCE(SUM(quantity),0) FROM stock_movements WHERE product_id = products.id)')->count();
            $add($count, 'منتجات تحت حد التنبيه', 'admin.products');
        }
        if ($user->can('custody.manage')) {
            $add(CustodyCount::where('status', 'pending')->count(), 'جرد بانتظار الاعتماد', 'admin.custody');
            $add(CustodyRemittance::where('status', 'pending')->count(), 'تسليمات نقدية بانتظار التأكيد', 'admin.custody');
            $stale = 0;
            foreach (Employee::with('account')->where('is_active', true)->get() as $e) {
                $last = CustodyCount::where('account_id', $e->account?->id ?? 0)->where('status', 'approved')->latest('occurred_on')->value('occurred_on');
                if (! $last || $last < CarbonImmutable::parse($today)->subDays(14)->toDateString()) {
                    $stale++;
                }
            }
            $add($stale, 'عهد لم تجرد منذ 14 يومًا', 'admin.custody');
        }
        $lastMonth = CarbonImmutable::parse($today)->subMonthNoOverflow()->format('Y-m');
        if ($user->can('periods.lock')) {
            $add(! PeriodLock::where('month', $lastMonth)->exists() ? 1 : 0, 'الشهر السابق لم يقفل', 'admin.periods');
        }
        if ($user->can('salaries.pay')) {
            $count = Employee::where('is_active', true)->where('monthly_salary_cents', '>', 0)->whereNotIn('id', LedgerTransaction::effective()->where('period_month', $lastMonth)->whereIn('type', ['salary', 'advance_deduction'])->whereNotNull('employee_id')->select('employee_id'))->count();
            $add($count, 'رواتب الشهر السابق لم تصرف', 'admin.employees');
        }
        if ($user->can('site.messages')) {
            $add(ContactMessage::where('is_read', false)->count(), 'رسائل لم تقرأ', 'admin.messages.index');
        }

        return $rows;
    }
}
