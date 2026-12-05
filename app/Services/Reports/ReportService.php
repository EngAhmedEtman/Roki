<?php

namespace App\Services\Reports;

use App\Models\Account;
use App\Models\CourierSettlement;
use App\Models\CustodyCount;
use App\Models\CustomerOrder;
use App\Models\CustomerOrderItem;
use App\Models\Employee;
use App\Models\LedgerCategory;
use App\Models\LedgerTransaction;
use App\Models\OrderSupply;
use App\Models\Partner;
use App\Models\PeriodLock;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\Finance\BalanceService;
use App\Services\Orders\OrderFinanceService;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\PurchaseService;
use App\Support\CairoDate;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class ReportService
{
    public function daily(string $date): array
    {
        $start = CarbonImmutable::parse($date, 'Africa/Cairo')->startOfDay();
        $end = $start->addDay();
        $orders = CustomerOrder::withTrashed();
        $rows = LedgerTransaction::with(['fromAccount', 'toAccount', 'category'])->whereDate('occurred_on', $date)->orderBy('id')->get();
        $opening = app(BalanceService::class)->allBalances($start->subDay()->toDateString());
        $balances = [];
        foreach (Account::all() as $a) {
            $in = (int) $rows->where('to_account_id', $a->id)->sum('amount_cents');
            $out = (int) $rows->where('from_account_id', $a->id)->sum('amount_cents');
            $balances[] = ['الحساب' => $a->name, 'أول اليوم' => $opening[$a->id] ?? 0, 'الداخل' => $in, 'الخارج' => $out, 'آخر اليوم' => ($opening[$a->id] ?? 0) + $in - $out];
        }
        $total = ['الحساب' => 'الإجمالي'];
        foreach (['أول اليوم', 'الداخل', 'الخارج', 'آخر اليوم'] as $key) {
            $total[$key] = array_sum(array_column($balances, $key));
        }
        $balances[] = $total;
        $summary = ['طلبات جديدة' => (clone $orders)->where('created_at', '>=', $start->utc())->where('created_at', '<', $end->utc())->count(), 'طلبات تم تسليمها' => (clone $orders)->whereDate('delivered_on', $date)->whereNull('cancelled_at')->count(), 'طلبات ملغاة' => (clone $orders)->where('cancelled_at', '>=', $start->utc())->where('cancelled_at', '<', $end->utc())->count(), 'قيمة الطلبات الجديدة' => (int) (clone $orders)->where('created_at', '>=', $start->utc())->where('created_at', '<', $end->utc())->sum('total_cents'), 'ربح الطلبات المسلمة' => $this->orderTotals($date, $date)['gross_profit']];
        $flows = $rows->groupBy('type')->map(fn ($g, $type) => ['النوع' => __('finance.types.'.$type), 'المبلغ' => (int) $g->sum('amount_cents')])->values()->all();
        $byAccount = [];
        foreach ($rows as $row) {
            foreach (['to_account_id' => 'داخل', 'from_account_id' => 'خارج'] as $field => $label) {
                if ($row->$field) {
                    $account = $field === 'to_account_id' ? $row->toAccount?->name : $row->fromAccount?->name;
                    $byAccount[] = ['الحساب' => $account, 'النوع' => __('finance.types.'.$row->type), 'الاتجاه' => $label, 'المبلغ' => $row->amount_cents, 'التصنيف' => $row->category?->name ?? '—'];
                }
            }
        }

        return ['title' => 'التقرير اليومي', 'period' => $date, 'summary' => $summary, 'sections' => ['أرصدة الحسابات' => $balances, 'الحركة حسب النوع' => $flows, 'الداخل والخارج حسب الحساب' => $byAccount], 'money_columns' => ['أول اليوم', 'الداخل', 'الخارج', 'آخر اليوم', 'المبلغ'], 'money_summary' => ['قيمة الطلبات الجديدة', 'ربح الطلبات المسلمة']];
    }

    private function orderTotals(string $from, string $to): array
    {
        $q = CustomerOrder::withTrashed()->whereDateBetween('delivered_on', [$from, $to])->whereNull('cancelled_at');
        $ids = (clone $q)->select('id');
        $s = (clone $q)->selectRaw('COUNT(*) AS count, COALESCE(SUM(subtotal_cents),0) AS sales, COALESCE(SUM(discount_cents),0) AS discounts, COALESCE(SUM(shipping_cents),0) AS shipping, COALESCE(SUM(total_cents),0) AS revenue')->first()->getAttributes();
        $s = array_map('intval', $s);
        $s['products'] = (int) CustomerOrderItem::where('kind', 'product')->whereIn('customer_order_id', clone $ids)->selectRaw('COALESCE(SUM(quantity * unit_cost_cents),0) AS cost')->value('cost');
        $s['supplies'] = (int) OrderSupply::whereIn('customer_order_id', clone $ids)->selectRaw('COALESCE(SUM(quantity * unit_cost_cents),0) AS cost')->value('cost');
        // The printed lines' cost counts even when no print shop bill was recorded for the order.
        $s['printing'] = (int) (clone $q)->sum('print_cost_cents') + (int) SupplierBill::where('type', 'print')->whereIn('customer_order_id', (clone $q)->where('print_cost_cents', 0)->select('id'))->sum('amount_cents');
        $s['direct'] = (int) LedgerTransaction::effective()->whereIn('type', ['expense', 'partner_paid_expense'])->whereIn('customer_order_id', clone $ids)->sum('amount_cents');
        $s['commissions'] = (int) CustomerOrder::withTrashed()->whereIn('id', clone $ids)->sum('commission_cents');
        $s['gross_profit'] = $s['revenue'] - $s['products'] - $s['supplies'] - $s['printing'] - $s['direct'] - $s['commissions'];
        $s['missing_cost'] = (int) CustomerOrder::withTrashed()->whereIn('id', clone $ids)->whereHas('items', fn ($q) => $q->whereNull('unit_cost_cents'))->count();

        return $s;
    }

    public function monthly(string $month): array
    {
        CairoDate::monthRange($month);
        if (PeriodLock::where('month', $month)->exists()) {
            return Cache::rememberForever('profit:'.$month, fn () => $this->calculateMonth($month));
        }

        return $this->calculateMonth($month);
    }

    private function calculateMonth(string $month): array
    {
        [$from,$to] = CairoDate::monthRange($month);
        $s = $this->orderTotals($from, $to);
        $base = LedgerTransaction::effective()->where('period_month', $month)->whereNull('customer_order_id');
        // Commission payouts are already counted on their orders (month of delivery), so they are not expensed again here.
        $expenses = (clone $base)->whereIn('type', ['expense', 'partner_paid_expense'])->where(fn ($q) => $q->whereNull('ledger_category_id')->orWhere('ledger_category_id', '!=', (int) LedgerCategory::where('key', 'commissions')->value('id')))->with('category')->get();
        $salary = (int) (clone $base)->whereIn('type', ['salary', 'advance_deduction'])->sum('amount_cents');
        $short = (int) (clone $base)->where('type', 'custody_shortage')->sum('amount_cents');
        $income = (int) (clone $base)->whereIn('type', ['other_income', 'custody_surplus'])->sum('amount_cents');
        $net = $s['gross_profit'] - $expenses->sum('amount_cents') - $salary - $short + $income;
        $summary = ['إجمالي المبيعات' => $s['sales'], 'الخصومات' => $s['discounts'], 'صافي المبيعات' => $s['sales'] - $s['discounts'], 'الشحن على العملاء' => $s['shipping'], 'تكلفة المنتجات' => $s['products'], 'المستلزمات' => $s['supplies'], 'الطباعة' => $s['printing'], 'شحن الشركة ومصروفات الأوردرات' => $s['direct'], 'عمولات الموظفين' => $s['commissions'], 'مجمل الربح' => $s['gross_profit'], 'المصروفات العامة' => (int) $expenses->sum('amount_cents'), 'الرواتب' => $salary, 'عجز العهد' => $short, 'الإيرادات الأخرى' => $income, 'صافي الربح' => (int) $net];
        $partners = Partner::where('is_active', true)->orderBy('id')->get();
        $shares = [];
        $allocated = 0;
        foreach ($partners as $i => $p) {
            $share = Money::divide($net * $p->share_bp, 10000);
            $shares[] = ['الشريك' => $p->name, 'نصيب الربح' => $share];
            $allocated += $share;
        }
        if ($shares && $partners->sum('share_bp') === 10000) {
            $shares[0]['نصيب الربح'] += $net - $allocated;
        }
        $previous = CarbonImmutable::parse($from)->subMonth()->format('Y-m');
        [$pf,$pt] = CairoDate::monthRange($previous);
        $prior = $this->orderTotals($pf, $pt);
        $indicators = [['المؤشر' => 'الطلبات المسلمة', 'القيمة' => $s['count']], ['المؤشر' => 'متوسط قيمة الطلب بالجنيه', 'القيمة' => Money::number($s['count'] ? Money::divide($s['revenue'], $s['count']) : 0)], ['المؤشر' => 'متوسط ربح الطلب بالجنيه', 'القيمة' => Money::number($s['count'] ? Money::divide($s['gross_profit'], $s['count']) : 0)], ['المؤشر' => 'هامش صافي الربح %', 'القيمة' => Money::number($s['revenue'] ? Money::divide($net * 10000, $s['revenue']) : 0)], ['المؤشر' => 'تغير المبيعات عن الشهر السابق %', 'القيمة' => $prior['revenue'] ? Money::number(Money::divide(($s['revenue'] - $prior['revenue']) * 10000, $prior['revenue'])) : '—']];
        $categories = $expenses->groupBy(fn ($r) => $r->category?->name ?? 'أخرى')->map(fn ($g, $name) => ['التصنيف' => $name, 'المبلغ' => (int) $g->sum('amount_cents')])->values()->all();
        $sources = CustomerOrder::withTrashed()->whereDateBetween('delivered_on', [$from, $to])->whereNull('cancelled_at')->selectRaw('source, COUNT(*) AS count, SUM(total_cents) AS revenue')->groupBy('source')->get()->map(fn ($r) => ['المصدر' => CustomerOrder::SOURCES[$r->source] ?? $r->source, 'العدد' => (int) $r->count, 'المبيعات' => (int) $r->revenue])->all();
        $ads = $expenses->where('ledger_category_id', LedgerCategory::where('key', 'ads')->value('id'))->groupBy('platform')->map(function ($g, $platform) use ($from, $to) {
            $q = CustomerOrder::withTrashed()->whereDateBetween('delivered_on', [$from, $to])->whereNull('cancelled_at')->where('source', $platform);
            $count = (clone $q)->count();
            $sales = (int) $q->sum('total_cents');
            $spend = (int) $g->sum('amount_cents');

            return ['المنصة' => $platform, 'المبلغ' => $spend, 'الطلبات' => $count, 'تكلفة الطلب' => $count ? Money::divide($spend, $count) : 0, 'العائد لكل جنيه' => Money::number($spend ? Money::divide($sales * 100, $spend) : 0)];
        })->values()->all();
        $tops = CustomerOrderItem::join('customer_orders', 'customer_orders.id', '=', 'customer_order_items.customer_order_id')->whereDateBetween('customer_orders.delivered_on', [$from, $to])->whereNull('customer_orders.cancelled_at')->selectRaw('customer_order_items.title, customer_order_items.kind, SUM(customer_order_items.quantity) AS quantity, SUM(customer_order_items.total_cents) AS revenue')->groupBy('customer_order_items.title', 'customer_order_items.kind')->orderByDesc('quantity')->limit(20)->get()->map(fn ($r) => ['الصنف' => $r->title, 'النوع' => CustomerOrderItem::KINDS[$r->kind] ?? 'منتج', 'الكمية' => (int) $r->quantity, 'المبيعات' => (int) $r->revenue])->all();
        $cash = $this->cashRange($from, $to);
        $daily = CustomerOrder::withTrashed()->whereDateBetween('delivered_on', [$from, $to])->whereNull('cancelled_at')->selectRaw('delivered_on, SUM(total_cents) AS total')->groupBy('delivered_on')->orderBy('delivered_on')->get()->map(fn ($r) => ['اليوم' => $r->delivered_on->format('d/m/Y'), 'المبيعات' => (int) $r->total])->all();
        $pendingIds = CustomerOrder::withTrashed()->whereNull('delivered_on')->whereNull('cancelled_at')->select('id');
        $pending = (int) LedgerTransaction::effective()->whereIn('type', ['expense', 'partner_paid_expense'])->whereIn('customer_order_id', $pendingIds)->sum('amount_cents') + (int) SupplierBill::whereIn('customer_order_id', clone $pendingIds)->sum('amount_cents');
        $explanation = [['البند' => 'تكاليف طلبات لم تسلم بعد', 'المبلغ' => $pending], ['البند' => 'الفلوس مع أراميكس', 'المبلغ' => array_sum(array_intersect_key(app(BalanceService::class)->allBalances($to), Account::where('type', 'courier')->pluck('id')->flip()->all()))], ['البند' => 'المشتريات خلال الشهر', 'المبلغ' => (int) Purchase::whereDateBetween('occurred_on', [$from, $to])->sum('total_cents')], ['البند' => 'مسحوبات الشركاء', 'المبلغ' => (int) LedgerTransaction::effective()->where('type', 'partner_withdrawal')->whereDateBetween('occurred_on', [$from, $to])->sum('amount_cents')]];

        $warnings = $this->costWarnings($s['missing_cost'], 'اتسلم الشهر ده', (clone $base)->whereIn('type', ['expense', 'partner_paid_expense']));

        return ['title' => 'الأرباح والخسائر', 'period' => $month, 'warnings' => $warnings, 'summary' => $summary, 'money_summary' => array_keys($summary), 'sections' => ['المؤشرات' => $indicators, 'المبيعات اليومية' => $daily, 'المصروفات حسب التصنيف' => $categories, 'نصيب الشركاء' => $shares, 'الأكثر مبيعًا' => $tops, 'مصادر الطلبات' => $sources, 'الإعلانات حسب المنصة' => $ads, 'مطابقة الخزنة' => $cash, 'فروق النقدية عن الربح' => $explanation], 'money_columns' => ['المبلغ', 'نصيب الربح', 'المبيعات', 'تكلفة الطلب', 'أول المدة', 'الداخل', 'الخارج', 'آخر المدة'], 'chart' => $daily];
    }

    /**
     * The "case": if every open order is delivered and its money collected, do I end up in profit,
     * and how much money will I actually hold? Nothing here is saved; the two assumptions
     * (Aramex shipping for orders not shipped yet, and other expenses still to pay) only shape the answer.
     */
    public function forecast(string $month, ?int $courierGuess = null, int $otherExpenses = 0): array
    {
        $realised = $this->monthly($month)['summary'];
        $finance = app(OrderFinanceService::class);
        $shippingCategory = LedgerCategory::where('key', 'shipping')->value('id');
        // Default guess: the average of what Aramex actually charged on the last 20 orders.
        $recent = LedgerTransaction::effective()->where('type', 'expense')->where('ledger_category_id', $shippingCategory)->whereNotNull('customer_order_id')->latest('id')->limit(20)->pluck('amount_cents');
        $average = $recent->isNotEmpty() ? Money::divide((int) $recent->sum(), $recent->count()) : 0;
        $courierGuess ??= $average;

        $rows = [];
        $t = ['revenue' => 0, 'remaining' => 0, 'profit' => 0, 'courier' => 0, 'guessed' => 0, 'print_unbilled' => 0];
        $open = CustomerOrder::whereNull('delivered_on')->whereNull('cancelled_at')->where('status', '!=', 'cancelled')->orderBy('delivery_date')->orderBy('id')->get();
        foreach ($open as $order) {
            $p = $finance->profitability($order);
            $guess = 0;
            $paidCourier = $finance->courierCost($order);
            if ($order->delivery_method === 'aramex' && ! $paidCourier && ! $order->courier_cost_cents) {
                $guess = $courierGuess;
                $t['guessed']++;
            }
            // Typed but not paid yet (the order hasn't shipped): it is still money to go out.
            if (! $paidCourier && $order->courier_cost_cents) {
                $t['courier'] += (int) $order->courier_cost_cents;
            }
            $profit = $p['profit'] - $guess;
            $rows[] = ['الطلب' => $order->code.' · '.$order->customer_name, 'الحالة' => CustomerOrder::STATUSES[$order->status] ?? $order->status, 'ميعاد التسليم' => $order->delivery_date?->format('d/m/Y') ?? '—', 'العميل هيدفع' => $order->total_cents, 'باقي تحصيله' => $order->balance_cents, 'التكلفة' => $p['products'] + $p['supplies'] + $p['printing'] + $p['direct'] + $p['commission'] + $guess, 'منها شحن أراميكس' => $guess ? Money::number($guess).' (متوقع)' : ($order->courier_cost_cents ? Money::number($order->courier_cost_cents).($paidCourier ? ' (اتدفع)' : ' (لسه)') : '—'), 'الربح' => $profit];
            $t['revenue'] += $order->total_cents;
            $t['remaining'] += $order->balance_cents;
            $t['profit'] += $profit;
            $t['courier'] += $guess;
            if (! SupplierBill::where('customer_order_id', $order->id)->where('type', 'print')->exists()) {
                $t['print_unbilled'] += (int) $order->print_cost_cents;
            }
        }

        // Salaries of the month not paid yet.
        $salaries = 0;
        foreach (Employee::where('is_active', true)->where('monthly_salary_cents', '>', 0)->get() as $employee) {
            $paid = (int) LedgerTransaction::effective()->where('employee_id', $employee->id)->where('period_month', $month)->whereIn('type', ['salary', 'advance_deduction'])->sum('amount_cents');
            $salaries += max(0, (int) $employee->monthly_salary_cents - $paid);
        }
        $net = (int) ($realised['صافي الربح'] ?? 0);
        $expected = $net + $t['profit'] - $salaries - $otherExpenses;

        // Money: what I hold now, what is still coming in, and what still has to go out.
        $balances = app(BalanceService::class)->allBalances();
        $accounts = Account::get(['id', 'type']);
        $cashNow = (int) $accounts->where('type', '!=', 'courier')->sum(fn ($a) => $balances[$a->id] ?? 0);
        $withCourier = (int) $accounts->where('type', 'courier')->sum(fn ($a) => $balances[$a->id] ?? 0);
        $inventory = app(InventoryService::class);
        $reserved = $inventory->reserved();
        $toBuy = 0;
        foreach (Product::whereIn('id', $reserved->keys()->merge(StockMovement::groupBy('product_id')->havingRaw('SUM(quantity) < 0')->pluck('product_id'))->unique())->get() as $product) {
            $toBuy += InventoryService::toBuy($inventory->quantity($product), (int) ($reserved[$product->id] ?? 0)) * (int) $product->cost_cents;
        }
        $purchases = app(\App\Services\Inventory\PurchaseService::class);
        $suppliers = (int) Supplier::pluck('id')->sum(fn ($id) => max(0, $purchases->supplierBalance($id)));
        $commissions = app(\App\Services\Orders\CommissionService::class);
        $unpaidCommission = (int) Employee::get()->sum(fn ($e) => max(0, $commissions->position($e)['unpaid']));
        $openCommission = (int) collect($open)->sum(fn ($o) => $finance->profitability($o)['commission']);
        $cashEnd = $cashNow + $withCourier + $t['remaining'] - $t['courier'] - $toBuy - $suppliers - $t['print_unbilled'] - $unpaidCommission - $openCommission - $salaries - $otherExpenses;

        $profitRows = [
            ['البند' => 'صافي ربح الشهر لحد النهارده (الأوردرات اللي اتسلمت − المصروفات والرواتب اللي اتصرفت)', 'المبلغ' => $net],
            ['البند' => '+ ربح الأوردرات المفتوحة لو اتسلمت كلها ('.count($rows).' أوردر)', 'المبلغ' => $t['profit']],
            ['البند' => '− رواتب الشهر اللي لسه ماتصرفتش', 'المبلغ' => -$salaries],
            ['البند' => '− مصروفات تانية لسه هتصرفها (إنت كاتبها فوق)', 'المبلغ' => -$otherExpenses],
            ['البند' => $expected >= 0 ? '= هتبقى كسبان' : '= هتبقى خسران', 'المبلغ' => $expected],
        ];
        $cashRows = [
            ['البند' => 'الفلوس اللي معاك دلوقتي (كل الحسابات والعهد)', 'المبلغ' => $cashNow],
            ['البند' => '+ فلوس مع أراميكس لسه ماتحولتلكش', 'المبلغ' => $withCourier],
            ['البند' => '+ باقي فلوس الأوردرات المفتوحة (بعد العربون)', 'المبلغ' => $t['remaining']],
            ['البند' => '− شحن أراميكس للأوردرات اللي لسه ماتشحنتش', 'المبلغ' => -$t['courier']],
            ['البند' => '− بضاعة ناقصة لازم تشتريها للأوردرات', 'المبلغ' => -$toBuy],
            ['البند' => '− عليك للموردين والمطابع', 'المبلغ' => -($suppliers + $t['print_unbilled'])],
            ['البند' => '− عمولات الموظفين (المستحقة + على الأوردرات المفتوحة)', 'المبلغ' => -($unpaidCommission + $openCommission)],
            ['البند' => '− رواتب الشهر اللي لسه ماتصرفتش', 'المبلغ' => -$salaries],
            ['البند' => '− مصروفات تانية لسه هتصرفها', 'المبلغ' => -$otherExpenses],
            ['البند' => '= هيبقى معاك فلوس', 'المبلغ' => $cashEnd],
        ];
        $summary = [
            'صافي الربح المتوقع' => $expected,
            'الفلوس اللي هتبقى معاك' => $cashEnd,
            'ربح الأوردرات المفتوحة' => $t['profit'],
            'باقي تحصيله' => $t['remaining'],
            'الطلبات المفتوحة' => count($rows),
        ];
        $verdict = ($expected >= 0 ? 'لو كل الأوردرات المفتوحة اتسلمت واتحصلت فلوسها هتبقى كسبان ' : 'لو كل الأوردرات المفتوحة اتسلمت واتحصلت فلوسها هتبقى خسران ').Money::number(abs($expected)).' ج.م الشهر ده، وهيبقى معاك '.Money::number($cashEnd).' ج.م فلوس.';

        return [
            'title' => 'لو كل حاجة اتنفذت', 'period' => $month, 'summary' => $summary,
            'money_summary' => ['صافي الربح المتوقع', 'الفلوس اللي هتبقى معاك', 'ربح الأوردرات المفتوحة', 'باقي تحصيله'],
            'sections' => ['هتكسب ولا هتخسر؟' => $profitRows, 'هيبقى معاك كام فلوس؟' => $cashRows, 'الأوردرات المفتوحة' => $rows],
            'money_columns' => ['المبلغ', 'العميل هيدفع', 'باقي تحصيله', 'التكلفة', 'الربح'],
            'verdict' => ['text' => $verdict, 'tone' => $expected >= 0 ? 'success' : 'danger'],
            'warnings' => $this->costWarnings(collect($open)->filter(fn ($o) => $o->items()->whereNull('unit_cost_cents')->exists())->count(), 'مفتوح', LedgerTransaction::whereRaw('1 = 0')),
            'assumptions' => ['courier' => $courierGuess, 'courier_average' => $average, 'guessed' => $t['guessed'], 'expenses' => $otherExpenses],
            'note' => 'الربح غير الفلوس: البضاعة اللي اشتريتها قبل كده بتتحسب تكلفة في الربح لكن فلوسها خرجت خلاص. التكاليف بأسعار التكلفة الحالية أو اللي كتبتها على الأوردر. عمولة أراميكس على تحويل التحصيل ومسحوبات الشركاء مش داخلين.',
        ];
    }

    /**
     * What would make a profit figure wrong: delivered orders with a line whose cost was never typed,
     * and printing or shipping booked as a general expense while orders already carry those costs.
     */
    private function costWarnings(int $missing, string $when, $generalExpenses): array
    {
        $warnings = [];
        if ($missing) {
            $warnings[] = "⚠ {$missing} أوردر {$when} فيه بنود من غير تكلفة — الربح هنا أكبر من الحقيقي. افتحهم من الطلبات (فلتر \"ناقصها تكلفة\") واكتب التكلفة.";
        }
        $categories = LedgerCategory::whereIn('key', ['printing', 'shipping'])->pluck('id');
        $double = (int) (clone $generalExpenses)->whereIn('ledger_category_id', $categories)->sum('amount_cents');
        if ($double) {
            $warnings[] = '⚠ فيه '.Money::number($double).' ج.م مصروفات طباعة أو شحن متسجلة كمصروف عام (مش على أوردر). لو دي تكلفة أوردرات إنت كاتب تكلفتها في الأوردر نفسه، كده بتتخصم مرتين — اعكسها من سجل الحركات.';
        }

        return $warnings;
    }

    /**
     * Profit of each order on its own and the total: delivered in a period, every order, the last N, or chosen ones.
     * Open orders can be added as an estimate. In a period, the general expenses and salaries of that period come off too.
     */
    public function ordersProfit(array $f): array
    {
        $scope = $f['scope'] ?? 'period';
        $from = $f['from'] ?? substr(CairoDate::today(), 0, 8).'01';
        $to = $f['to'] ?? CairoDate::today();
        $open = (bool) ($f['include_open'] ?? false);
        $q = CustomerOrder::query()->whereNull('cancelled_at')->with('items', 'salesEmployee');
        $label = '';
        switch ($scope) {
            case 'all':
                $label = 'كل الأوردرات';
                break;
            case 'last':
                $count = max(1, min(1000, (int) ($f['last'] ?? 10)));
                $q->whereIn('id', CustomerOrder::whereNull('cancelled_at')->when(! $open, fn ($x) => $x->whereNotNull('delivered_on'))->latest('id')->limit($count)->pluck('id'));
                $label = 'آخر '.$count.' أوردر';
                break;
            case 'orders':
                $ids = [];
                foreach (preg_split('/[\s,،]+/u', (string) ($f['orders'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $part) {
                    if (preg_match('/^(?:ROK-)?0*(\d+)\s*-\s*(?:ROK-)?0*(\d+)$/i', $part, $m)) {
                        $ids = array_merge($ids, range(min($m[1], $m[2]), min(max($m[1], $m[2]), min($m[1], $m[2]) + 999)));
                    } elseif (preg_match('/^(?:ROK-)?0*(\d+)$/i', $part, $m)) {
                        $ids[] = (int) $m[1];
                    }
                }
                $q->whereIn('id', $ids ?: [0]);
                $label = 'أوردرات مختارة';
                $open = true;
                break;
            default:
                $scope = 'period';
                $q->where(fn ($x) => $x->whereDateBetween('delivered_on', [$from, $to])->when($open, fn ($y) => $y->orWhere(fn ($z) => $z->whereNull('delivered_on')->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to))));
                $label = 'من '.CarbonImmutable::parse($from)->format('d/m/Y').' لـ '.CarbonImmutable::parse($to)->format('d/m/Y');
        }
        if (! $open && $scope !== 'orders') {
            $q->whereNotNull('delivered_on');
        }
        $finance = app(OrderFinanceService::class);
        $rows = [];
        $t = ['count' => 0, 'revenue' => 0, 'products' => 0, 'printing' => 0, 'supplies' => 0, 'direct' => 0, 'commission' => 0, 'profit' => 0, 'missing' => 0, 'open' => 0, 'zero_commission' => 0];
        $byEmployee = [];
        foreach ($q->orderBy('delivered_on')->orderBy('id')->limit(3000)->get() as $order) {
            $p = $finance->profitability($order);
            $t['count']++;
            foreach (['revenue', 'products', 'printing', 'supplies', 'direct', 'commission', 'profit'] as $k) {
                $t[$k] += $p[$k];
            }
            $t['missing'] += $p['missing'] ? 1 : 0;
            $t['open'] += $order->delivered_on ? 0 : 1;
            $seller = $order->salesEmployee;
            // Delivered while the employee had no agreed rate: the commission was fixed at zero.
            $zero = $seller && $order->delivered_on && ! $p['commission'] && $seller->commission_type !== 'none';
            $t['zero_commission'] += $zero ? 1 : 0;
            $key = $seller?->name ?? 'من غير موظف';
            $byEmployee[$key] ??= ['الموظف' => $key, 'النسبة المتفق عليها' => $seller ? ($seller->commission_type === 'none' ? 'مالوش عمولة' : $seller->commissionLabel()) : '—', 'عدد الأوردرات' => 0, 'المبيعات' => 0, 'العمولة' => 0, 'ربح الأوردرات بعد العمولة' => 0];
            $byEmployee[$key]['عدد الأوردرات']++;
            $byEmployee[$key]['المبيعات'] += max(0, $order->subtotal_cents - $order->discount_cents);
            $byEmployee[$key]['العمولة'] += $p['commission'];
            $byEmployee[$key]['ربح الأوردرات بعد العمولة'] += $p['profit'];
            $rows[] = ['الطلب' => $order->code.' · '.$order->customer_name, 'اتسلم' => $order->delivered_on?->format('d/m/Y') ?? 'لسه ('.(CustomerOrder::STATUSES[$order->status] ?? $order->status).')', 'الموظف' => $seller?->name ?? '—', 'العميل دفع' => $p['revenue'], 'المنتجات' => $p['products'], 'الطباعة' => $p['printing'], 'المستلزمات' => $p['supplies'], 'الشحن ومصروفاته' => $p['direct'], 'العمولة' => $p['commission'], 'الربح' => $p['profit'], 'ملاحظة' => $p['missing'] ? '⚠ '.$p['missing'].' بند من غير تكلفة' : ($zero ? '⚠ العمولة اتحسبت صفر' : '—')];
        }
        $summary = [
            'ربح الأوردرات' => $t['profit'],
            'العملاء دفعوا' => $t['revenue'],
            'التكلفة' => $t['revenue'] - $t['profit'],
            'متوسط ربح الأوردر' => $t['count'] ? Money::divide($t['profit'], $t['count']) : 0,
            'عدد الأوردرات' => $t['count'],
            'هامش الربح %' => $t['revenue'] ? Money::number(Money::divide($t['profit'] * 10000, $t['revenue'])) : '0',
        ];
        $calc = [
            ['البند' => 'العملاء دفعوا (شامل الشحن عليهم)', 'المبلغ' => $t['revenue']],
            ['البند' => '− تكلفة المنتجات', 'المبلغ' => -$t['products']],
            ['البند' => '− الطباعة', 'المبلغ' => -$t['printing']],
            ['البند' => '− مستلزمات التغليف', 'المبلغ' => -$t['supplies']],
            ['البند' => '− شركة الشحن ومصروفات الأوردرات', 'المبلغ' => -$t['direct']],
            ['البند' => '− عمولات الموظفين', 'المبلغ' => -$t['commission']],
            ['البند' => '= ربح الأوردرات', 'المبلغ' => $t['profit']],
        ];
        $general = LedgerTransaction::effective()->whereNull('customer_order_id')->whereDateBetween('occurred_on', [$from, $to]);
        if ($scope === 'period') {
            $commissionCategory = (int) LedgerCategory::where('key', 'commissions')->value('id');
            $expenses = (int) (clone $general)->whereIn('type', ['expense', 'partner_paid_expense'])->where(fn ($x) => $x->whereNull('ledger_category_id')->orWhere('ledger_category_id', '!=', $commissionCategory))->sum('amount_cents');
            $salaries = (int) (clone $general)->whereIn('type', ['salary', 'advance_deduction'])->sum('amount_cents');
            $short = (int) (clone $general)->where('type', 'custody_shortage')->sum('amount_cents');
            $income = (int) (clone $general)->whereIn('type', ['other_income', 'custody_surplus'])->sum('amount_cents');
            $net = $t['profit'] - $expenses - $salaries - $short + $income;
            $calc[] = ['البند' => '− المصروفات العامة في الفترة', 'المبلغ' => -$expenses];
            $calc[] = ['البند' => '− الرواتب في الفترة', 'المبلغ' => -$salaries];
            if ($short) {
                $calc[] = ['البند' => '− عجز العهد', 'المبلغ' => -$short];
            }
            if ($income) {
                $calc[] = ['البند' => '+ إيرادات أخرى', 'المبلغ' => $income];
            }
            $calc[] = ['البند' => $net >= 0 ? '= صافي ربحك في الفترة' : '= صافي خسارتك في الفترة', 'المبلغ' => $net];
            $summary = ['صافي الربح في الفترة' => $net] + $summary;
        }
        $warnings = $this->costWarnings($t['missing'], 'في التقرير', $scope === 'period' ? (clone $general)->whereIn('type', ['expense', 'partner_paid_expense']) : LedgerTransaction::whereRaw('1 = 0'));
        if ($t['open']) {
            $warnings[] = 'فيه '.$t['open'].' أوردر لسه ماتسلمش داخلين في الحسبة كربح متوقع.';
        }
        if ($t['zero_commission']) {
            $warnings[] = 'فيه '.$t['zero_commission'].' أوردر اتسلم قبل ما تتحدد نسبة الموظف، فعمولته اتحسبت صفر. لو عايز تتحسب: افتح الأوردر واعمل "حفظ" من التعديل.';
        }
        $money = ['ربح الأوردرات', 'العملاء دفعوا', 'التكلفة', 'متوسط ربح الأوردر', 'صافي الربح في الفترة'];

        return [
            'title' => 'أرباح الأوردرات', 'period' => $label, 'summary' => $summary, 'money_summary' => $money,
            'sections' => ['الحسبة' => $calc, 'عمولات الموظفين' => array_values($byEmployee), 'ربح كل أوردر' => $rows],
            'money_columns' => ['المبلغ', 'العميل دفع', 'المنتجات', 'الطباعة', 'المستلزمات', 'الشحن ومصروفاته', 'العمولة', 'الربح', 'المبيعات', 'ربح الأوردرات بعد العمولة'],
            'warnings' => $warnings,
            'filters' => ['scope' => $scope, 'from' => $from, 'to' => $to, 'last' => (int) ($f['last'] ?? 10), 'orders' => (string) ($f['orders'] ?? ''), 'include_open' => $open && $scope !== 'orders'],
            'note' => 'الربح = اللي العميل دفعه − التكاليف اللي إنت كاتبها على كل أوردر. الأوردرات بتتحسب بتاريخ تسليمها.',
        ];
    }

    public function cashRange(string $from, string $to): array
    {
        $balances = app(BalanceService::class);
        $opening = $balances->allBalances(CarbonImmutable::parse($from)->subDay()->toDateString());
        $rows = LedgerTransaction::whereDateBetween('occurred_on', [$from, $to])->get();

        return Account::all()->map(function ($a) use ($opening, $rows) {
            $in = (int) $rows->where('to_account_id', $a->id)->sum('amount_cents');
            $out = (int) $rows->where('from_account_id', $a->id)->sum('amount_cents');

            return ['الحساب' => $a->name, 'أول المدة' => $opening[$a->id] ?? 0, 'الداخل' => $in, 'الخارج' => $out, 'آخر المدة' => ($opening[$a->id] ?? 0) + $in - $out];
        })->all();
    }

    public function supplemental(string $kind, string $month): array
    {
        [$from,$to] = CairoDate::monthRange($month);
        $balances = app(BalanceService::class);
        $inventory = app(InventoryService::class);
        $rows = [];
        $title = '';
        switch ($kind) {
            case 'partners':$title = 'كشف الشركاء';
                foreach (Partner::all() as $p) {
                    $v = $balances->partnerPosition($p, [$from, $to]);
                    $rows[] = ['الشريك' => $p->name, 'المساهمات' => $v['contributions'], 'المصروفات الشخصية' => $v['expenses'], 'المسحوبات' => $v['withdrawals'], 'صافي الفترة' => $v['net'], 'الصافي التراكمي' => $balances->partnerPosition($p)['net']];
                }
                break;
            case 'inventory':$title = 'تقرير المخزون';
                foreach (Product::orderBy('name')->get() as $p) {
                    foreach (StockLocation::all() as $l) {
                        $qty = $inventory->quantity($p, $l->id);
                        if (! $p->track_stock && $qty === 0) {
                            continue;
                        }
                        $alert = $qty < 0 ? 'مطلوب شراء '.abs($qty) : ($p->track_stock && $qty <= $p->min_qty ? 'تحت الحد الأدنى' : '—');
                        $rows[] = ['الصنف' => $p->name, 'النوع' => $p->stock_label, 'المخزن' => $l->name, 'الكمية' => $qty, 'سعر التكلفة' => $p->cost_cents, 'قيمة المخزون' => max(0, $qty) * $p->cost_cents, 'التنبيه' => $alert];
                    }
                }
                break;
            case 'courier':$title = 'تقرير أراميكس';
                foreach (CustomerOrder::withTrashed()->where('payment_status', 'with_courier')->get() as $o) {
                    $age = (int) $o->delivered_on->diffInDays(now('Africa/Cairo')->startOfDay(), true);
                    $rows[] = ['الطلب' => $o->code, 'العميل' => $o->customer_name, 'الأيام' => $age, 'الفئة' => $age <= 3 ? '0–3' : ($age <= 7 ? '4–7' : 'أكثر من 7'), 'المبلغ' => (int) $o->transactions()->effective()->where('type', 'courier_receivable')->sum('amount_cents')];
                }
                break;
            case 'suppliers':$title = 'أرصدة الموردين';
                foreach (Supplier::all() as $s) {
                    $bills = (int) $s->bills()->sum('amount_cents');
                    $balance = app(PurchaseService::class)->supplierBalance($s->id);
                    $rows[] = ['المورد' => $s->name, 'الفواتير' => $bills, 'المدفوع' => $bills - $balance, 'الباقي عليك' => $balance];
                }
                break;
            case 'salaries':$title = 'الرواتب والسلف';
                $commissionCategory = (int) LedgerCategory::where('key', 'commissions')->value('id');
                foreach (Employee::all() as $e) {
                    $q = LedgerTransaction::effective()->where('employee_id', $e->id)->where('period_month', $month);
                    $paid = (int) (clone $q)->where('type', 'salary')->sum('amount_cents');
                    $deducted = (int) (clone $q)->where('type', 'advance_deduction')->sum('amount_cents');
                    $rows[] = ['الموظف' => $e->name, 'الراتب الشهري' => (int) $e->monthly_salary_cents, 'المدفوع' => $paid, 'خصم السلف' => $deducted, 'الباقي من الراتب' => max(0, (int) $e->monthly_salary_cents - $paid - $deducted), 'عمولات اتصرفت' => (int) LedgerTransaction::effective()->where('employee_id', $e->id)->where('type', 'expense')->where('ledger_category_id', $commissionCategory)->where('period_month', $month)->sum('amount_cents'), 'السلف المفتوحة' => $balances->employeePosition($e)];
                }
                break;
            case 'custody':$title = 'تقرير العهد';
                foreach (Employee::with(['account', 'stockLocation'])->get() as $e) {
                    $rows[] = ['الموظف' => $e->name, 'النقدية' => $e->account ? $balances->accountBalance($e->account) : 0, 'آخر جرد' => CustodyCount::where('account_id', $e->account?->id ?? 0)->where('status', 'approved')->latest('id')->value('occurred_on') ?? 'لم يجرد', 'بانتظار الاعتماد' => CustodyCount::where('account_id', $e->account?->id ?? 0)->where('status', 'pending')->count()];
                }
                break;
        }
        $sections = [$title => $rows];
        if ($kind === 'courier') {
            $settlements = CourierSettlement::whereNull('reversed_at')->whereDateBetween('occurred_on', [$from, $to])->get();
            $sections['التسويات والعمولات'] = $settlements->map(fn ($s) => ['التاريخ' => $s->occurred_on->format('d/m/Y'), 'المتوقع' => (int) $s->expected_cents, 'المستلم' => (int) $s->received_cents, 'العمولة' => (int) $s->fee_cents, 'الزيادة' => (int) $s->surplus_cents])->all();
            $sections['متوسط العمولة'] = [['المبلغ' => $settlements->count() ? Money::divide((int) $settlements->sum('fee_cents'), $settlements->count()) : 0]];
        }
        if ($kind === 'inventory') {
            $sections['استهلاك الأصناف'] = StockMovement::with('product')->whereNotNull('customer_order_id')->whereDateBetween('occurred_on', [$from, $to])->get()->groupBy('product_id')->map(fn ($g) => ['الصنف' => $g->first()->product?->name, 'صافي الكمية المستهلكة' => -(int) $g->sum('quantity')])->values()->all();
        }

        return ['title' => $title, 'period' => $month, 'summary' => [], 'money_summary' => [], 'sections' => $sections, 'money_columns' => ['سعر التكلفة', 'المتوقع', 'المستلم', 'العمولة', 'الزيادة', 'المساهمات', 'المصروفات الشخصية', 'المسحوبات', 'صافي الفترة', 'الصافي التراكمي', 'قيمة المخزون', 'المبلغ', 'الفواتير', 'الرصيد', 'الباقي عليك', 'المدفوع', 'خصم السلف', 'السلف المفتوحة', 'النقدية', 'الراتب الشهري', 'الباقي من الراتب', 'عمولات اتصرفت']];
    }
}
