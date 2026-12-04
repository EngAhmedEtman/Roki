<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\CustodyCount;
use App\Models\CustodyRemittance;
use App\Models\Employee;
use App\Models\LedgerCategory;
use App\Models\LedgerTransaction;
use App\Models\StockLocation;
use App\Services\Finance\BalanceService;
use App\Services\Finance\CustodyService;
use App\Services\Finance\LedgerService;
use App\Services\Inventory\InventoryService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CustodyController extends Controller
{
    public function receipt(Request $request, LedgerTransaction $transaction)
    {
        $employee = $this->own($request);
        abort_unless($transaction->from_account_id === $employee->account?->id || $transaction->to_account_id === $employee->account?->id, 403);
        abort_unless($transaction->receipt_path && Storage::disk('local')->exists($transaction->receipt_path), 404);

        return response()->file(Storage::disk('local')->path($transaction->receipt_path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function own(Request $r): Employee
    {
        $e = $r->user()->employee;
        abort_unless($e && $e->is_active, 403);

        return $e;
    }

    public function index(Request $r, BalanceService $balances, InventoryService $inventory)
    {
        $own = $r->route()->getName() === 'admin.my-custody';
        $employees = $own ? collect([$this->own($r)]) : Employee::with(['account', 'stockLocation'])->get();
        $accountIds = $employees->pluck('account.id')->filter();
        $locationIds = $employees->pluck('stockLocation.id')->filter();
        $counts = CustodyCount::with(['account', 'location'])->where(fn ($q) => $q->whereIn('account_id', $accountIds)->orWhereIn('stock_location_id', $locationIds))->latest('id')->paginate(30);
        $remittances = CustodyRemittance::with(['fromAccount', 'toAccount'])->whereIn('from_account_id', $accountIds)->latest('id')->limit(30)->get();
        $stock = \App\Models\StockMovement::whereIn('stock_location_id', $locationIds)->selectRaw('stock_location_id, product_id, SUM(quantity) as qty')->groupBy('stock_location_id', 'product_id')->havingRaw('SUM(quantity) <> 0')->get()
            ->groupBy('stock_location_id')->map(fn ($rows) => $rows->pluck('qty', 'product_id')->map(fn ($v) => (int) $v));
        $orders = \App\Models\CustomerOrder::whereIn('delivery_employee_id', $employees->pluck('id'))->whereNotIn('status', ['completed', 'cancelled', 'delivered'])->latest('id')->get()->groupBy('delivery_employee_id');
        $transactions = $own && $employees->first()?->account
            ? LedgerTransaction::with(['fromAccount', 'toAccount', 'category'])->where(fn ($q) => $q->where('from_account_id', $employees->first()->account->id)->orWhere('to_account_id', $employees->first()->account->id))->latest('occurred_on')->latest('id')->limit(50)->get()
            : collect();

        return view('admin.custody.index', [
            'employees' => $employees, 'own' => $own, 'counts' => $counts, 'remittances' => $remittances,
            'accountBalances' => $balances->allBalances(), 'stock' => $stock, 'orders' => $orders, 'transactions' => $transactions,
            'products' => \App\Models\Product::where('track_stock', true)->orderBy('name')->get()->keyBy('id'),
            'allProducts' => \App\Models\Product::pluck('name', 'id'),
            'expenseCategories' => LedgerCategory::whereIn('key', ['transport', 'shipping', 'expense_other'])->pluck('name', 'id'),
            'receiveAccounts' => Account::where('is_active', true)->whereNotIn('type', ['courier', 'custody'])->orderBy('sort_order')->pluck('name', 'id'),
        ]);
    }

    public function count(Request $r, CustodyService $s)
    {
        $d = $r->validate(['kind' => 'required|in:cash,stock', 'account_id' => 'required_if:kind,cash|nullable|exists:accounts,id', 'stock_location_id' => 'required_if:kind,stock|nullable|exists:stock_locations,id', 'amount' => 'required_if:kind,cash|nullable|string', 'counts' => 'required_if:kind,stock|nullable|array', 'counts.*' => 'integer|min:0', 'occurred_on' => 'required|date_format:Y-m-d', 'idempotency_key' => 'required|uuid', 'notes' => 'nullable|string|max:3000']);
        if ($d['kind'] === 'cash') {
            $a = Account::findOrFail($d['account_id']);
            if (! $r->user()->can('custody.manage')) {
                abort_unless($a->employee_id === $this->own($r)->id, 403);
            }
            $s->countCash($a, Money::parse($d['amount']), $d['occurred_on'], $d['idempotency_key'], $d['notes'] ?? null);
        } else {
            $l = StockLocation::findOrFail($d['stock_location_id']);
            if (! $r->user()->can('custody.manage')) {
                abort_unless($l->employee_id === $this->own($r)->id, 403);
            }
            $s->countStock($l, array_map('intval', $d['counts']), $d['occurred_on'], $d['idempotency_key'], $d['notes'] ?? null);
        }

        return back()->with('success', 'الجرد بانتظار الاعتماد، ولم يؤثر على الأرصدة.');
    }

    public function approve(Request $r, CustodyCount $count, CustodyService $s)
    {
        $d = $r->validate(['action' => 'required|in:approve,reject,advance', 'reason' => 'required|string|max:3000']);
        $s->approve($count, $d['action'] === 'advance', $d['action'] === 'reject', $d['reason']);

        return back()->with('success', 'تمت مراجعة الجرد.');
    }

    public function remit(Request $r, CustodyService $s)
    {
        $d = $r->validate(['amount' => 'required|string', 'account_id' => 'required|exists:accounts,id', 'occurred_on' => 'required|date_format:Y-m-d', 'idempotency_key' => 'required|uuid']);
        $e = $this->own($r);
        $s->remit($e->account, Account::findOrFail($d['account_id']), Money::parse($d['amount']), $d['occurred_on'], $d['idempotency_key']);

        return back()->with('success', 'تسليم النقدية بانتظار تأكيد المستلم.');
    }

    public function receive(Request $r, CustodyRemittance $remittance, CustodyService $s)
    {
        $d = $r->validate(['action' => 'required|in:approve,reject']);
        $s->receive($remittance, $d['action'] === 'reject');

        return back()->with('success', 'تمت مراجعة تسليم النقدية.');
    }

    public function expense(Request $r, LedgerService $s)
    {
        $d = $r->validate(['amount' => 'required|string', 'ledger_category_id' => 'required|exists:ledger_categories,id', 'occurred_on' => 'required|date_format:Y-m-d', 'idempotency_key' => 'required|uuid', 'receipt' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120', 'notes' => 'nullable|string|max:3000']);
        $e = $this->own($r);
        $cat = LedgerCategory::findOrFail($d['ledger_category_id']);
        abort_unless(in_array($cat->key, ['transport', 'shipping', 'expense_other'], true), 403);
        $path = null;
        if ($r->hasFile('receipt')) {
            $path = $r->file('receipt')->storeAs('receipts/'.now('Africa/Cairo')->format('Y/m'), Str::uuid().'.'.$r->file('receipt')->extension(), 'local');
        }try {
            $s->record('expense', ['amount_cents' => Money::parse($d['amount']), 'ledger_category_id' => $cat->id, 'from_account_id' => $e->account->id, 'employee_id' => $e->id, 'occurred_on' => $d['occurred_on'], 'idempotency_key' => $d['idempotency_key'], 'receipt_path' => $path, 'notes' => $d['notes'] ?? null]);
        } catch (\Throwable $ex) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }throw $ex;
        }

        return back()->with('success', 'تم تسجيل المصروف من عهدتك.');
    }
}
