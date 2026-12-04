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
        $summary = ['إجمالي المبيعات' => $s['sales'], 'الخصومات' => $s['discounts'], 'صافي المبيعات' => $s['sales'] - $s['discounts'], 'شحن العملاء' => $s['shipping'], 'تكلفة المنتجات' => $s['products'], 'المستلزمات' => $s['supplies'], 'الطباعة' => $s['printing'], 'الشحن والتكاليف المباشرة' => $s['direct'], 'عمولات الموظفين' => $s['commissions'], 'مجمل الربح' => $s['gross_profit'], 'المصروفات العامة' => (int) $expenses->sum('amount_cents'), 'الرواتب' => $salary, 'عجز العهد' => $short, 'الإيرادات الأخرى' => $income, 'صافي الربح' => (int) $net];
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

        return ['title' => 'الأرباح والخسائر', 'period' => $month, 'summary' => $summary, 'money_summary' => array_keys($summary), 'sections' => ['المؤشرات' => $indicators, 'المبيعات اليومية' => $daily, 'المصروفات حسب التصنيف' => $categories, 'نصيب الشركاء' => $shares, 'الأكثر مبيعًا' => $tops, 'مصادر الطلبات' => $sources, 'الإعلانات حسب المنصة' => $ads, 'مطابقة الخزنة' => $cash, 'فروق النقدية عن الربح' => $explanation], 'money_columns' => ['المبلغ', 'نصيب الربح', 'المبيعات', 'تكلفة الطلب', 'أول المدة', 'الداخل', 'الخارج', 'آخر المدة'], 'chart' => $daily];
    }

    /**
     * "If every open order is delivered and paid, where do I end up?"
     * Realised profit of the month (delivered orders minus the month's general expenses and salaries)
     * plus the expected profit of every order not delivered yet (any month), costed with the
     * current product prices, its supplies, print bill, linked expenses and the seller's commission.
     */
    public function forecast(string $month): array
    {
        $realised = $this->monthly($month)['summary'];
        $finance = app(OrderFinanceService::class);
        $rows = [];
        $totals = ['revenue' => 0, 'paid' => 0, 'cost' => 0, 'profit' => 0];
        $open = CustomerOrder::whereNull('delivered_on')->whereNull('cancelled_at')->where('status', '!=', 'cancelled')->orderBy('delivery_date')->orderBy('id')->get();
        foreach ($open as $order) {
            $p = $finance->profitability($order);
            $cost = $p['products'] + $p['supplies'] + $p['printing'] + $p['direct'] + $p['commission'];
            $rows[] = ['الطلب' => $order->code.' · '.$order->customer_name, 'الحالة' => CustomerOrder::STATUSES[$order->status] ?? $order->status, 'ميعاد التسليم' => $order->delivery_date?->format('d/m/Y') ?? '—', 'القيمة' => $order->total_cents, 'المدفوع' => $order->paid_cents, 'الباقي' => $order->total_cents - $order->paid_cents, 'التكلفة المتوقعة' => $cost, 'الربح المتوقع' => $p['profit']];
            $totals['revenue'] += $order->total_cents;
            $totals['paid'] += $order->paid_cents;
            $totals['cost'] += $cost;
            $totals['profit'] += $p['profit'];
        }
        $general = (int) ($realised['المصروفات العامة'] ?? 0) + (int) ($realised['الرواتب'] ?? 0) + (int) ($realised['عجز العهد'] ?? 0);
        $summary = [
            'صافي ربح الشهر المحقق' => (int) ($realised['صافي الربح'] ?? 0),
            'الطلبات المفتوحة' => count($rows),
            'قيمة الطلبات المفتوحة' => $totals['revenue'],
            'باقي تحصيله منها' => $totals['revenue'] - $totals['paid'],
            'تكلفتها المتوقعة' => $totals['cost'],
            'ربحها المتوقع' => $totals['profit'],
            'مصروفات الشهر ورواتبه' => $general,
            'صافي الربح المتوقع' => (int) ($realised['صافي الربح'] ?? 0) + $totals['profit'],
        ];
        $explanation = [
            ['البند' => 'مجمل ربح الطلبات اللي اتسلمت الشهر ده', 'المبلغ' => (int) ($realised['مجمل الربح'] ?? 0)],
            ['البند' => '+ الإيرادات الأخرى', 'المبلغ' => (int) ($realised['الإيرادات الأخرى'] ?? 0)],
            ['البند' => '− المصروفات العامة والرواتب وعجز العهد (اللي اتصرفت فعلاً)', 'المبلغ' => -$general],
            ['البند' => '= صافي الربح المحقق', 'المبلغ' => (int) ($realised['صافي الربح'] ?? 0)],
            ['البند' => '+ الربح المتوقع من الطلبات المفتوحة لو اتسلمت كلها', 'المبلغ' => $totals['profit']],
            ['البند' => '= صافي الربح المتوقع', 'المبلغ' => $summary['صافي الربح المتوقع']],
        ];

        return ['title' => 'الربح المتوقع لو كل الطلبات اتسلمت', 'period' => $month, 'summary' => $summary, 'money_summary' => array_values(array_diff(array_keys($summary), ['الطلبات المفتوحة'])), 'sections' => ['الحسبة' => $explanation, 'الطلبات المفتوحة' => $rows], 'money_columns' => ['المبلغ', 'القيمة', 'المدفوع', 'الباقي', 'التكلفة المتوقعة', 'الربح المتوقع'], 'note' => 'تكلفة المنتجات محسوبة بسعر التكلفة الحالي، والطباعة والمستلزمات والشحن المسجل على الطلب، وعمولة الموظف. أي مصروف لسه ماتصرفش مش داخل.'];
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
                    $rows[] = ['المورد' => $s->name, 'الفواتير' => (int) $s->bills()->sum('amount_cents'), 'الرصيد' => app(PurchaseService::class)->supplierBalance($s->id)];
                }
                break;
            case 'salaries':$title = 'الرواتب والسلف';
                foreach (Employee::all() as $e) {
                    $q = LedgerTransaction::effective()->where('employee_id', $e->id)->where('period_month', $month);
                    $rows[] = ['الموظف' => $e->name, 'المدفوع' => (int) (clone $q)->where('type', 'salary')->sum('amount_cents'), 'خصم السلف' => (int) (clone $q)->where('type', 'advance_deduction')->sum('amount_cents'), 'السلف المفتوحة' => $balances->employeePosition($e)];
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

        return ['title' => $title, 'period' => $month, 'summary' => [], 'money_summary' => [], 'sections' => $sections, 'money_columns' => ['سعر التكلفة', 'المتوقع', 'المستلم', 'العمولة', 'الزيادة', 'المساهمات', 'المصروفات الشخصية', 'المسحوبات', 'صافي الفترة', 'الصافي التراكمي', 'قيمة المخزون', 'المبلغ', 'الفواتير', 'الرصيد', 'المدفوع', 'خصم السلف', 'السلف المفتوحة', 'النقدية']];
    }
}
