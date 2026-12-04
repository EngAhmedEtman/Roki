<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\CustomerOrder;
use App\Models\Employee;
use App\Models\LedgerCategory;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Role;
use App\Models\Setting;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Finance\LedgerService;
use App\Services\Finance\PayrollService;
use App\Services\Inventory\PurchaseService;
use App\Services\Orders\CourierSettlementService;
use App\Services\Orders\OrderFinanceService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FinanceScenarioSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new \RuntimeException('بيانات التجربة للبيئة المحلية والاختبارات فقط.');
        }
        if (Account::where('identifier', 'finance-scenario')->exists()) {
            return;
        }
        $key = fn () => (string) Str::uuid();
        $password = getenv('ROKI_SMOKE_PASSWORD') ?: Str::password(24);
        $owner = User::factory()->create(['email' => 'smoke-owner@roki.test', 'name' => 'مالك التجربة', 'is_active' => true, 'role_id' => Role::where('key', 'owner')->value('id'), 'password' => $password]);
        $worker = User::factory()->create(['email' => 'smoke-employee@roki.test', 'name' => 'موظف التجربة', 'is_active' => true, 'role_id' => Role::where('key', 'employee')->value('id'), 'password' => $password]);
        auth()->login($owner);
        DB::transaction(function () use ($key, $worker) {
            Partner::create(['name' => 'الشريك أ', 'share_bp' => 5000]);
            Partner::create(['name' => 'الشريك ب', 'share_bp' => 5000]);
            $ledger = app(LedgerService::class);
            $cash = Account::create(['name' => 'نقدي التجربة', 'type' => 'cash', 'identifier' => 'finance-scenario']);
            $ledger->record('opening_balance', ['to_account_id' => $cash->id, 'amount_cents' => 1000000, 'occurred_on' => '2026-12-01']);
            $e = Employee::create(['name' => 'موظف التجربة', 'user_id' => $worker->id, 'monthly_salary_cents' => 30000]);
            $custody = Account::create(['name' => 'عهدة التجربة', 'type' => 'custody', 'employee_id' => $e->id]);
            StockLocation::create(['name' => 'عهدة التجربة', 'type' => 'custody', 'employee_id' => $e->id]);
            $supplier = Supplier::create(['name' => 'مورد التجربة', 'type' => 'goods']);
            $printer = Supplier::create(['name' => 'مطبعة التجربة', 'type' => 'print']);
            $product = Product::create(['name' => 'شيكولاتة التجربة', 'unit' => 'قطعة', 'sale_price_cents' => 1000, 'min_qty' => 10]);
            $location = StockLocation::where('is_default', true)->value('id');
            foreach ([500, 700] as $cost) {
                app(PurchaseService::class)->purchase($supplier->id, [['product_id' => $product->id, 'stock_location_id' => $location, 'quantity' => 100, 'unit_cost_cents' => $cost]], '2026-12-01', $key(), 10000, $cash->id);
            }
            $order = CustomerOrder::create(['customer_name' => 'عميل السيناريو', 'phone' => '01012345678', 'address' => 'القاهرة', 'subtotal_cents' => 113000, 'shipping_cents' => 7000, 'total_cents' => 120000, 'delivery_method' => 'aramex', 'print_cost_cents' => 5000, 'print_supplier_id' => $printer->id, 'source' => 'facebook']);
            $order->items()->create(['kind' => 'product', 'title' => $product->name, 'product_id' => $product->id, 'quantity' => 10, 'unit_price_cents' => 11300, 'unit_cost_cents' => 700, 'total_cents' => 113000]);
            app(PurchaseService::class)->printBill($order);
            $finance = app(OrderFinanceService::class);
            $finance->recordPayment($order, 30000, $cash->id, '2026-12-01', $key());
            $ledger->record('expense', ['from_account_id' => $cash->id, 'ledger_category_id' => LedgerCategory::where('key', 'shipping')->value('id'), 'customer_order_id' => $order->id, 'amount_cents' => 10000, 'occurred_on' => '2026-12-01']);
            $finance->markDelivered($order, '2026-12-02');
            app(CourierSettlementService::class)->settle([$order->id], 87000, $cash->id, '2026-12-03', $key());
            $ledger->record('expense', ['from_account_id' => $cash->id, 'ledger_category_id' => LedgerCategory::where('key', 'ads')->value('id'), 'platform' => 'facebook', 'amount_cents' => 20000, 'occurred_on' => '2026-12-02']);
            $ledger->record('employee_advance', ['from_account_id' => $cash->id, 'employee_id' => $e->id, 'amount_cents' => 20000, 'occurred_on' => '2026-12-02']);
            app(PayrollService::class)->pay($e, 10000, 20000, $cash->id, '2026-12', '2026-12-03', $key());
            $ledger->record('other_income', ['to_account_id' => $cash->id, 'ledger_category_id' => LedgerCategory::where('key', 'design_sale')->value('id'), 'amount_cents' => 5000, 'occurred_on' => '2026-12-03']);
            $ledger->record('transfer', ['from_account_id' => $cash->id, 'to_account_id' => $custody->id, 'amount_cents' => 10000, 'occurred_on' => '2026-12-03']);
            $pending = CustomerOrder::create(['customer_name' => 'عميل تحصيل', 'phone' => '01112345678', 'address' => 'الجيزة', 'subtotal_cents' => 55000, 'total_cents' => 55000, 'delivery_method' => 'aramex']);
            $finance->markDelivered($pending, '2026-12-04');
            CustomerOrder::create(['customer_name' => 'طلب الموظف', 'phone' => '01212345678', 'address' => 'القاهرة', 'subtotal_cents' => 15000, 'total_cents' => 15000, 'delivery_method' => 'employee', 'delivery_employee_id' => $e->id]);
            Setting::updateOrCreate(['key' => 'system_initialized'], ['value' => '2026-12-01']);
        });
    }
}
