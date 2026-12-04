<?php

namespace App\Http\Controllers;

use App\Http\Requests\FinanceRequest;
use App\Models\Account;
use App\Models\CustodyCount;
use App\Models\Employee;
use App\Models\LedgerCategory;
use App\Models\LedgerTransaction;
use App\Models\Partner;
use App\Models\PeriodLock;
use App\Models\Setting;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Services\ActivityLogger;
use App\Services\Finance\BalanceService;
use App\Services\Finance\LedgerService;
use App\Services\Finance\PayrollService;
use App\Services\Finance\PeriodLockService;
use App\Support\CairoDate;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class FinanceController extends Controller
{
    public function treasury(BalanceService $balances)
    {
        return view('admin.finance.treasury', ['accounts' => Account::orderBy('sort_order')->get(), 'balances' => $balances->allBalances()]);
    }

    public function account(Request $r, Account $account, BalanceService $balances)
    {
        $range = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $from = $range['from'] ?? date('Y-m-01', strtotime(CairoDate::today()));
        $to = $range['to'] ?? CairoDate::today();
        $opening = $balances->accountBalance($account, CarbonImmutable::parse($from)->subDay()->toDateString());
        $rows = LedgerTransaction::with(['fromAccount', 'toAccount', 'category'])->where(fn ($q) => $q->where('from_account_id', $account->id)->orWhere('to_account_id', $account->id))->whereBetween('occurred_on', [$from, $to])->orderBy('occurred_on')->orderBy('id')->get();
        $running = $opening;
        foreach ($rows as $row) {
            $running += ($row->to_account_id === $account->id ? $row->amount_cents : 0) - ($row->from_account_id === $account->id ? $row->amount_cents : 0);
            $row->running_cents = $running;
        }

        if ($r->query('export') === 'csv') {
            Gate::authorize('reports.export');

            return response()->streamDownload(function () use ($rows, $opening) {
                $stream = fopen('php://output', 'w');
                fwrite($stream, "\xEF\xBB\xBF");
                fputcsv($stream, ['التاريخ', 'النوع', 'المبلغ', 'الرصيد'], ',', '"', '');
                fputcsv($stream, ['', 'رصيد أول المدة', '', Money::number($opening)], ',', '"', '');
                foreach ($rows as $row) {
                    fputcsv($stream, [$row->occurred_on->format('d/m/Y'), __('finance.types.'.$row->type), Money::number($row->amount_cents), Money::number($row->running_cents)], ',', '"', '');
                }
                fclose($stream);
            }, 'account-'.$account->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('admin.finance.account', compact('account', 'rows', 'opening', 'running', 'from', 'to'));
    }

    public function saveAccount(Request $r, ?Account $account = null)
    {
        $r->merge(['allow_negative' => $r->boolean('allow_negative')]);
        $data = $r->validate(['name' => 'required|string|max:200', 'type' => ['required', Rule::in(array_keys(Account::TYPES))], 'identifier' => 'nullable|string|max:100', 'partner_id' => 'nullable|exists:partners,id', 'employee_id' => 'required_if:type,custody|nullable|exists:employees,id', 'allow_negative' => 'boolean', 'is_active' => 'required|boolean']);
        DB::transaction(function () use ($account, $data) {
            if ($account && LedgerTransaction::where(fn ($q) => $q->where('from_account_id', $account->id)->orWhere('to_account_id', $account->id))->exists() && ($account->type !== $data['type'] || $account->employee_id != ($data['employee_id'] ?? null))) {
                abort(422, 'لا يمكن تغيير نوع أو صاحب حساب له حركات.');
            }
            if ($data['type'] !== 'custody') {
                $data['employee_id'] = null;
            }
            $before = $account?->toArray();
            $account ??= new Account;
            $account->fill($data)->save();
            ActivityLogger::log('account.saved', $account, ['before' => $before, 'after' => $account->toArray()]);
        });

        return back()->with('success', 'تم حفظ الحساب.');
    }

    public function transactions(Request $r)
    {
        $filters = $r->validate(['type' => 'nullable|string|max:30', 'account_id' => 'nullable|integer', 'ledger_category_id' => 'nullable|integer', 'partner_id' => 'nullable|integer', 'employee_id' => 'nullable|integer', 'customer_order_id' => 'nullable|integer', 'created_by' => 'nullable|integer', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $query = LedgerTransaction::with(['fromAccount', 'toAccount', 'category', 'creator']);
        foreach ($filters as $key => $value) {
            if (! $value) {
                continue;
            }match ($key) {
                'account_id' => $query->where(fn ($q) => $q->where('from_account_id', $value)->orWhere('to_account_id', $value)),'from' => $query->whereDate('occurred_on', '>=', $value),'to' => $query->whereDate('occurred_on', '<=', $value),default => $query->where($key, $value)
            };
        }

        return view('admin.finance.transactions', ['rows' => $query->latest('occurred_on')->latest('id')->paginate(30)->withQueryString()]);
    }

    public function entry(Request $r)
    {
        $mode = match ($r->route()->getName()) {
            'admin.expenses' => 'expense','admin.income' => 'other_income',default => 'transfer'
        };

        return view('admin.finance.entry', compact('mode'));
    }

    public function record(FinanceRequest $r, LedgerService $ledger)
    {
        $d = $r->validated();
        if (! empty($d['is_opening'])) {
            Gate::authorize('users.manage');
        }
        if (LedgerTransaction::where('idempotency_key', $d['idempotency_key'])->exists()) {
            return back()->with('success', 'سبق حفظ العملية.');
        }
        $type = $d['type'] ?? 'expense';
        $ability = match ($type) {
            'expense','partner_paid_expense' => 'expenses.create','other_income' => 'income.create','transfer' => 'transfers.create','partner_contribution','partner_withdrawal','partner_settlement' => 'partners.manage','salary','employee_advance' => 'salaries.pay','supplier_payment' => 'suppliers.pay','opening_balance' => 'accounts.manage',default => abort(422)
        };
        Gate::authorize($ability);
        $row = collect($d)->except(['amount', 'fee', 'deduction', 'account_id', 'receipt', 'idempotency_key'])->filter(fn ($v) => $v !== null && $v !== '')->all();
        $row['amount_cents'] = Money::parse($d['amount']);
        $rows = [$row];
        $path = null;
        if ($r->hasFile('receipt')) {
            $path = $r->file('receipt')->storeAs('receipts/'.now('Africa/Cairo')->format('Y/m'), Str::uuid().'.'.$r->file('receipt')->extension(), 'local');
            $rows[0]['receipt_path'] = $path;
        }
        try {
            if ($type === 'salary') {
                app(PayrollService::class)->pay(Employee::findOrFail($d['employee_id']), $row['amount_cents'], Money::parse($d['deduction'] ?? '0'), (int) ($d['from_account_id'] ?? 0), $d['period_month'] ?? CairoDate::monthOf($d['occurred_on']), $d['occurred_on'], $d['idempotency_key']);
            } else {
                if ($type === 'transfer' && ($fee = Money::parse($d['fee'] ?? '0')) > 0) {
                    $rows[] = ['type' => 'expense', 'amount_cents' => $fee, 'from_account_id' => $d['from_account_id'], 'ledger_category_id' => LedgerCategory::where('key', 'transfer_fee')->value('id'), 'occurred_on' => $d['occurred_on']];
                }
                $ledger->recordGroup($rows, $d['idempotency_key']);
            }
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }throw $e;
        }

        return back()->with('success', 'تم تسجيل العملية.');
    }

    public function reverse(Request $r, LedgerTransaction $transaction, LedgerService $ledger)
    {
        $d = $r->validate(['reason' => 'required|string|max:3000']);
        abort_if($this->protectedGroup($transaction), 422, 'اعكس العملية من شاشتها الأصلية.');
        $ledger->reverse($transaction, $d['reason']);

        return back()->with('success', 'تم عكس المجموعة.');
    }

    public function replace(Request $r, LedgerTransaction $transaction, LedgerService $ledger)
    {
        $d = $r->validate(['reason' => 'required|string|max:3000', 'amount' => 'required|string', 'occurred_on' => 'required|date_format:Y-m-d', 'idempotency_key' => 'required|uuid']);
        abort_if($this->protectedGroup($transaction) || $transaction->reversal_of_id, 422, 'صحح العملية من شاشتها الأصلية.');
        if (LedgerTransaction::where('idempotency_key', $d['idempotency_key'])->exists()) {
            return back()->with('success', 'سبق حفظ التصحيح.');
        }
        $rows = LedgerTransaction::where('group_id', $transaction->group_id)->orderBy('id')->get()->map(function ($row) use ($transaction, $d) {
            $values = $row->only(['type', 'amount_cents', 'from_account_id', 'to_account_id', 'ledger_category_id', 'partner_id', 'counter_partner_id', 'employee_id', 'supplier_id', 'platform', 'period_month', 'is_opening', 'receipt_path']);
            $values['occurred_on'] = $d['occurred_on'];
            if (! in_array($row->type, ['salary', 'advance_deduction'], true)) {
                $values['period_month'] = CairoDate::monthOf($d['occurred_on']);
            }
            if ($row->id === $transaction->id) {
                $values['amount_cents'] = Money::parse($d['amount']);
            }
            $values['notes'] = $d['reason'];

            return $values;
        })->all();
        $ledger->replace($transaction, $rows, $d['reason'], $d['idempotency_key']);

        return back()->with('success', 'تم عكس المجموعة وحفظ التصحيح.');
    }

    public function settings(Request $r)
    {
        $d = $r->validate(['card_print_cost' => 'required|string', 'default_print_supplier_id' => 'nullable|exists:suppliers,id', 'default_courier_account_id' => 'nullable|exists:accounts,id', 'courier_aging_warn_days' => 'required|integer|min:1|max:365']);
        if (! empty($d['default_print_supplier_id'])) {
            abort_unless(Supplier::findOrFail($d['default_print_supplier_id'])->type === 'print', 422);
        }
        if (! empty($d['default_courier_account_id'])) {
            abort_unless(Account::findOrFail($d['default_courier_account_id'])->type === 'courier', 422);
        }
        $d['card_print_cost_cents'] = Money::parse($d['card_print_cost']);
        unset($d['card_print_cost']);
        DB::transaction(function () use ($d) {
            foreach ($d as $key => $value) {
                Setting::updateOrCreate(['key' => $key], ['value' => $value ?? '']);
            }
            ActivityLogger::log('finance.settings_updated', null, $d);
        });

        return back()->with('success', 'تم حفظ إعدادات التشغيل.');
    }

    private function protectedGroup(LedgerTransaction $transaction): bool
    {
        return LedgerTransaction::where('group_id', $transaction->group_id)->where(fn ($q) => $q->whereNotNull('customer_order_id')->orWhereNotNull('courier_settlement_id')->orWhereNotNull('custody_count_id'))->exists() || CustodyCount::where('group_id', $transaction->group_id)->exists();
    }

    public function receipt(LedgerTransaction $transaction)
    {
        abort_unless($transaction->receipt_path && Storage::disk('local')->exists($transaction->receipt_path), 404);

        return response()->file(Storage::disk('local')->path($transaction->receipt_path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function partners(BalanceService $b)
    {
        return view('admin.finance.partners', ['partners' => Partner::all(), 'balances' => $b, 'settlement' => $b->settlement()]);
    }

    public function savePartners(Request $r)
    {
        $data = $r->validate(['partners' => 'required|array|size:2', 'partners.*.id' => 'nullable|exists:partners,id', 'partners.*.name' => 'required|string|max:200', 'partners.*.share_bp' => 'required|integer|min:1|max:9999']);
        if (collect($data['partners'])->sum('share_bp') !== 10000) {
            abort(422, 'مجموع النسب يجب أن يساوي 10000.');
        }
        DB::transaction(function () use ($data) {
            foreach ($data['partners'] as $row) {
                $p = Partner::updateOrCreate(['id' => $row['id'] ?? null], collect($row)->except('id')->all() + ['is_active' => true]);
                ActivityLogger::log('partner.saved', $p);
            }
            abort_unless(Partner::where('is_active', true)->count() === 2 && (int) Partner::where('is_active', true)->sum('share_bp') === 10000, 422, 'يجب أن يكون هناك شريكان نشطان ومجموع النسب 10000.');
        });

        return back()->with('success', 'تم حفظ الشركاء.');
    }

    public function employees(BalanceService $balances)
    {
        return view('admin.finance.employees', ['employees' => Employee::with('account')->get(), 'balances' => $balances]);
    }

    public function saveEmployee(Request $r, ?Employee $employee = null)
    {
        $data = $r->validate(['name' => 'required|string|max:200', 'phone' => 'nullable|string|max:30', 'salary' => 'nullable|string', 'is_active' => 'required|boolean', 'hired_on' => 'nullable|date_format:Y-m-d']);
        DB::transaction(function () use ($data, $employee) {
            $data['monthly_salary_cents'] = Money::parse($data['salary'] ?? '0');
            unset($data['salary']);
            $employee ??= new Employee;
            $employee->fill($data)->save();
            Account::firstOrCreate(['employee_id' => $employee->id], ['name' => 'عهدة '.$employee->name, 'type' => 'custody']);
            Account::where('employee_id', $employee->id)->update(['is_active' => $employee->is_active]);
            if (Schema::hasTable('stock_locations')) {
                StockLocation::firstOrCreate(['employee_id' => $employee->id], ['name' => 'عهدة '.$employee->name, 'type' => 'custody']);
                StockLocation::where('employee_id', $employee->id)->update(['is_active' => $employee->is_active]);
            }
            ActivityLogger::log('employee.saved', $employee);
        });

        return back()->with('success', 'تم حفظ الموظف وعهدته.');
    }

    public function periods()
    {
        return view('admin.finance.periods', ['locks' => PeriodLock::orderByDesc('month')->get()]);
    }

    public function period(Request $r, PeriodLockService $service)
    {
        $d = $r->validate(['month' => 'required|date_format:Y-m', 'notes' => 'required|string|max:2000', 'action' => 'required|in:lock,unlock']);
        $service->{$d['action']}($d['month'], $d['notes']);

        return back()->with('success', 'تم تحديث الفترة.');
    }

    public function categories(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:200', 'kind' => 'required|in:expense,income']);
        LedgerCategory::create($d);

        return back()->with('success', 'تمت إضافة التصنيف.');
    }
}
