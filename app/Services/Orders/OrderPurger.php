<?php

namespace App\Services\Orders;

use App\Models\Account;
use App\Models\CustomerOrder;
use App\Models\PeriodLock;
use App\Services\ActivityLogger;
use App\Services\Finance\BalanceService;
use App\Services\Finance\LedgerVerifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Permanently removes customer orders and everything that exists only because of them:
 * items, supplies, files, revisions, print bills, stock movements, courier settlements,
 * customers and every money movement linked to them (with their whole groups and reversals).
 *
 * Accounts, partners, employees, products, purchases, suppliers and all website data
 * (designs, media, print studio, analytics, contact messages, settings) are never touched.
 */
class OrderPurger
{
    /** @return array<string, mixed> */
    public function plan(): array
    {
        $orders = DB::table('customer_orders')->pluck('id');
        // Every Aramex settlement exists only for orders; reversed ones have lost their order links, so take them all.
        $settlements = DB::table('courier_settlements')->pluck('id');
        $ledger = $this->closure('ledger_transactions', DB::table('ledger_transactions')->whereIn('customer_order_id', $orders)->orWhereIn('courier_settlement_id', $settlements)->pluck('id'));
        $stock = $this->closure('stock_movements', DB::table('stock_movements')->whereIn('customer_order_id', $orders)->pluck('id'));
        $customers = DB::table('customer_orders')->whereNotNull('customer_id')->distinct()->pluck('customer_id');

        return [
            'orders' => $orders,
            'settlements' => $settlements,
            'ledger' => $ledger,
            'stock' => $stock,
            'customers' => $customers,
            'counts' => [
                'الطلبات (شامل المؤرشفة)' => $orders->count(),
                'بنود الطلبات' => DB::table('customer_order_items')->whereIn('customer_order_id', $orders)->count(),
                'مستلزمات الطلبات' => DB::table('order_supplies')->whereIn('customer_order_id', $orders)->count(),
                'ملفات الطلبات' => DB::table('order_attachments')->whereIn('customer_order_id', $orders)->count(),
                'سجل تعديلات الطلبات' => DB::table('customer_order_revisions')->whereIn('customer_order_id', $orders)->count(),
                'فواتير المطبعة للطلبات' => DB::table('supplier_bills')->whereIn('customer_order_id', $orders)->count(),
                'تسويات أراميكس' => $settlements->count(),
                'حركات الفلوس' => $ledger->count(),
                'حركات المخزون' => $stock->count(),
                'العملاء' => $customers->count(),
            ],
            'balances' => $this->balancePreview($ledger),
            'locked_months' => PeriodLock::query()->pluck('month')->intersect(
                DB::table('ledger_transactions')->whereIn('id', $ledger)->pluck('period_month')->filter()
                    ->merge(DB::table('ledger_transactions')->whereIn('id', $ledger)->pluck('occurred_on')->map(fn ($d) => substr((string) $d, 0, 7)))
            )->unique()->values(),
        ];
    }

    /** @return array<string, int> */
    public function purge(): array
    {
        $plan = $this->plan();
        $files = collect();

        DB::transaction(function () use ($plan, &$files) {
            $orders = $plan['orders'];
            $files = DB::table('order_attachments')->whereIn('customer_order_id', $orders)->pluck('path')
                ->merge(DB::table('ledger_transactions')->whereIn('id', $plan['ledger'])->whereNotNull('receipt_path')->pluck('receipt_path'))
                ->merge($orders->map(fn ($id) => 'orders/'.$id));

            // The ledger and stock tables refuse updates and deletes by trigger; lift them only inside this transaction.
            $triggers = DB::table('sqlite_master')->where('type', 'trigger')->whereIn('name', ['ledger_immutable_update', 'ledger_immutable_delete', 'stock_immutable_update', 'stock_immutable_delete'])->pluck('sql', 'name');
            foreach ($triggers->keys() as $name) {
                DB::unprepared('DROP TRIGGER '.$name);
            }

            DB::table('courier_settlement_orders')->whereIn('courier_settlement_id', $plan['settlements'])->orWhereIn('customer_order_id', $orders)->delete();
            foreach ($plan['ledger']->chunk(500) as $ids) {
                DB::table('ledger_transactions')->whereIn('id', $ids)->update(['reversal_of_id' => null]);
            }
            foreach ($plan['ledger']->chunk(500) as $ids) {
                DB::table('ledger_transactions')->whereIn('id', $ids)->delete();
            }
            DB::table('courier_settlements')->whereIn('id', $plan['settlements'])->delete();
            foreach ($plan['stock']->chunk(500) as $ids) {
                DB::table('stock_movements')->whereIn('id', $ids)->update(['reversal_of_id' => null]);
            }
            foreach ($plan['stock']->chunk(500) as $ids) {
                DB::table('stock_movements')->whereIn('id', $ids)->delete();
            }
            DB::table('order_supplies')->whereIn('customer_order_id', $orders)->delete();
            DB::table('order_attachments')->whereIn('customer_order_id', $orders)->delete();
            DB::table('customer_order_revisions')->whereIn('customer_order_id', $orders)->delete();
            DB::table('supplier_bills')->whereIn('customer_order_id', $orders)->delete();
            DB::table('customer_order_items')->whereIn('customer_order_id', $orders)->delete();
            DB::table('customer_orders')->whereIn('id', $orders)->delete();
            DB::table('customers')->whereIn('id', $plan['customers'])->whereNotExists(fn ($q) => $q->from('customer_orders')->whereColumn('customer_orders.customer_id', 'customers.id'))->delete();

            foreach ($triggers as $sql) {
                DB::unprepared($sql);
            }

            $errors = app(LedgerVerifier::class)->errors();
            if ($errors) {
                throw new RuntimeException("تم إلغاء المسح بالكامل لأن المراجعة بعده فشلت:\n".implode("\n", $errors));
            }
            ActivityLogger::log('orders.purged', null, $plan['counts']);
        });

        // Files go only after the database change is committed.
        $disk = Storage::disk('local');
        foreach ($files->filter()->unique() as $path) {
            $disk->directoryExists($path) ? $disk->deleteDirectory($path) : $disk->delete($path);
        }

        return $plan['counts'];
    }

    /** Adds whole groups and reversal pairs until the set stops growing. */
    private function closure(string $table, Collection $ids): Collection
    {
        $ids = $ids->unique()->values();
        do {
            $before = $ids->count();
            $groups = DB::table($table)->whereIn('id', $ids)->whereNotNull('group_id')->distinct()->pluck('group_id');
            $ids = $ids
                ->merge(DB::table($table)->whereIn('group_id', $groups)->pluck('id'))
                ->merge(DB::table($table)->whereIn('reversal_of_id', $ids)->pluck('id'))
                ->merge(DB::table($table)->whereIn('id', $ids)->whereNotNull('reversal_of_id')->pluck('reversal_of_id'))
                ->unique()->values();
        } while ($ids->count() > $before);

        return $ids;
    }

    /** @return array<int, array{name: string, before: int, after: int}> */
    private function balancePreview(Collection $ledger): array
    {
        $balances = app(BalanceService::class);
        $rows = DB::table('ledger_transactions')->whereIn('id', $ledger)->get(['amount_cents', 'from_account_id', 'to_account_id']);
        $out = [];
        foreach (Account::orderBy('sort_order')->get() as $account) {
            $change = (int) $rows->where('to_account_id', $account->id)->sum('amount_cents') - (int) $rows->where('from_account_id', $account->id)->sum('amount_cents');
            if ($change !== 0) {
                $before = $balances->accountBalance($account);
                $out[] = ['name' => $account->name, 'before' => $before, 'after' => $before - $change];
            }
        }

        return $out;
    }
}
