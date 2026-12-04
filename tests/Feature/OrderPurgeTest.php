<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CustomerOrder;
use App\Models\Design;
use App\Models\LedgerTransaction;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Finance\BalanceService;
use App\Services\Finance\LedgerService;
use App\Services\Finance\LedgerVerifier;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\PurchaseService;
use App\Services\Orders\CourierSettlementService;
use App\Services\Orders\OrderFinanceService;
use App\Services\Orders\OrderPurger;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderPurgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_purge_removes_orders_and_all_their_movements_but_keeps_accounts_stock_purchases_and_website(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
        $cash = Account::create(['name' => 'نقدي', 'type' => 'cash']);
        $ledger = app(LedgerService::class);
        $ledger->record('opening_balance', ['to_account_id' => $cash->id, 'amount_cents' => 1000000, 'occurred_on' => '2026-12-01']);
        $expense = $ledger->record('expense', ['from_account_id' => $cash->id, 'ledger_category_id' => \App\Models\LedgerCategory::where('key', 'expense_other')->value('id'), 'amount_cents' => 5000, 'occurred_on' => '2026-12-01']);

        $product = Product::create(['name' => 'شيكولاتة', 'unit' => 'قطعة']);
        $location = StockLocation::where('is_default', true)->value('id');
        app(PurchaseService::class)->purchase(Supplier::create(['name' => 'مورد'])->id, [['product_id' => $product->id, 'stock_location_id' => $location, 'quantity' => 50, 'unit_cost_cents' => 500]], '2026-12-01', (string) Str::uuid(), 25000, $cash->id);
        $design = Design::create(['title' => 'تصميم الموقع']);

        $finance = app(OrderFinanceService::class);
        $ids = [];
        foreach ([30000, 45000] as $total) {
            $order = CustomerOrder::create(['customer_name' => 'عميل', 'phone' => '01012345678', 'address' => 'القاهرة', 'subtotal_cents' => $total, 'total_cents' => $total, 'delivery_method' => 'aramex']);
            $order->items()->create(['kind' => 'product', 'title' => 'شيكولاتة', 'product_id' => $product->id, 'quantity' => 5, 'unit_price_cents' => 1000, 'total_cents' => 5000]);
            $order->items()->create(['kind' => 'design', 'title' => 'كارت', 'design_id' => $design->id, 'quantity' => 10, 'unit_price_cents' => 100, 'total_cents' => 1000]);
            $finance->recordPayment($order, 10000, $cash->id, '2026-12-02', (string) Str::uuid());
            app(InventoryService::class)->deductForOrder($order, '2026-12-02');
            $finance->markDelivered($order, '2026-12-03');
            Storage::disk('local')->put('orders/'.$order->id.'/file.pdf', 'x');
            $ids[] = $order->id;
        }
        $settlement = app(CourierSettlementService::class)->settle($ids, 54000, $cash->id, '2026-12-04', (string) Str::uuid());
        app(CourierSettlementService::class)->reverse($settlement, 'خطأ');
        app(CourierSettlementService::class)->settle($ids, 55000, $cash->id, '2026-12-05', (string) Str::uuid());
        CustomerOrder::find($ids[1])->delete();

        $plan = app(OrderPurger::class)->plan();
        $this->assertSame(2, $plan['counts']['الطلبات (شامل المؤرشفة)']);

        app(OrderPurger::class)->purge();

        $this->assertSame(0, CustomerOrder::withTrashed()->count());
        $this->assertSame(0, DB::table('customer_order_items')->count());
        $this->assertSame(0, DB::table('courier_settlements')->count());
        $this->assertSame(0, LedgerTransaction::whereNotNull('customer_order_id')->count());
        $this->assertFalse(Storage::disk('local')->exists('orders/'.$ids[0].'/file.pdf'));
        // Money that never belonged to an order stays: opening balance, the expense and the purchase payment.
        $this->assertSame(1000000 - 5000 - 25000, app(BalanceService::class)->accountBalance($cash));
        $this->assertTrue(LedgerTransaction::whereKey($expense->id)->exists());
        $this->assertSame(1, Account::where('type', 'courier')->count());
        $this->assertSame(50, app(InventoryService::class)->quantity($product));
        $this->assertTrue($design->fresh() !== null);
        $this->assertSame([], app(LedgerVerifier::class)->errors());

        // The ledger is protected again afterwards.
        $this->expectException(QueryException::class);
        DB::table('ledger_transactions')->where('id', $expense->id)->delete();
    }

    public function test_command_only_previews_without_force(): void
    {
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
        CustomerOrder::create(['customer_name' => 'عميل', 'phone' => '01012345678', 'address' => 'القاهرة', 'subtotal_cents' => 1000, 'total_cents' => 1000, 'delivery_method' => 'pickup']);
        $this->artisan('roki:purge-orders')->assertExitCode(0);
        $this->assertSame(1, CustomerOrder::count());
    }
}
