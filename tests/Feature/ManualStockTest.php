<?php

namespace Tests\Feature;

use App\Models\ManualStockItem;
use App\Models\ManualStockMovement;
use App\Models\Role;
use App\Models\User;
use App\Support\StockQuantity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ManualStockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
    }

    private function createItem(string $quantity = '10.125', string $name = 'شوكولاتة خام'): ManualStockItem
    {
        $this->post(route('admin.manual-stock.items.store'), ['name' => $name, 'unit' => 'كجم', 'opening_quantity' => $quantity, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();

        return ManualStockItem::where('name', $name)->firstOrFail();
    }

    private function payload(ManualStockItem $item, string $type, string $quantity): array
    {
        return ['item_id' => $item->id, 'type' => $type, 'quantity' => $quantity, 'idempotency_key' => (string) Str::uuid(), 'expected_quantity' => $item->fresh()->quantity_milli];
    }

    public function test_creation_and_fractional_movements_are_exact(): void
    {
        $this->get(route('admin.manual-stock.index'))->assertOk()->assertSee('لا توجد أصناف هنا بعد');
        $item = $this->createItem('١٠٫١٢٥');
        $this->post(route('admin.manual-stock.move'), $this->payload($item, 'out', '٢٫٠٢٥'))->assertSessionHasNoErrors();
        $this->post(route('admin.manual-stock.move'), $this->payload($item, 'in', '0.001'))->assertSessionHasNoErrors();
        $this->assertSame(8101, $item->fresh()->quantity_milli);
        $this->assertSame(8101, (int) $item->movements()->sum('quantity_milli'));
        $this->assertSame('8.101', StockQuantity::number($item->fresh()->quantity_milli));
        $this->get(route('admin.manual-stock.index'))->assertOk()->assertSee('شوكولاتة خام')->assertSee('8.101');
    }

    public function test_count_can_set_zero_and_stale_counts_are_rejected(): void
    {
        $item = $this->createItem();
        $stale = $this->payload($item, 'count', '5');
        $this->post(route('admin.manual-stock.move'), $this->payload($item, 'in', '1'))->assertSessionHasNoErrors();
        $this->post(route('admin.manual-stock.move'), $stale)->assertSessionHasErrors('quantity');
        $this->post(route('admin.manual-stock.move'), $this->payload($item, 'count', '0'))->assertSessionHasNoErrors();
        $this->assertSame(0, $item->fresh()->quantity_milli);
        $movement = ManualStockMovement::latest('id')->firstOrFail();
        $this->assertSame(11125, $movement->before_milli);
        $this->assertSame(-11125, $movement->quantity_milli);
    }

    public function test_insufficient_stock_and_invalid_quantities_do_not_write(): void
    {
        $item = $this->createItem('1');
        foreach (['2', '0', '-1', '1.0001', '1e2', '1000000000'] as $quantity) {
            $this->post(route('admin.manual-stock.move'), $this->payload($item, 'out', $quantity))->assertSessionHasErrors('quantity');
        }
        $this->assertSame(1000, $item->fresh()->quantity_milli);
        $this->assertDatabaseCount('manual_stock_movements', 1);
    }

    public function test_duplicate_creates_and_movements_are_idempotent(): void
    {
        $data = ['name' => 'علب', 'unit' => 'قطعة', 'opening_quantity' => '100', 'idempotency_key' => (string) Str::uuid()];
        $this->post(route('admin.manual-stock.items.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.manual-stock.items.store'), $data)->assertSessionHasNoErrors();
        $item = ManualStockItem::firstOrFail();
        $movement = $this->payload($item, 'out', '10');
        $this->post(route('admin.manual-stock.move'), $movement)->assertSessionHasNoErrors();
        $this->post(route('admin.manual-stock.move'), $movement)->assertSessionHasNoErrors();
        $this->post(route('admin.manual-stock.move'), array_replace($movement, ['quantity' => '20']))->assertSessionHasErrors('quantity');
        $this->assertDatabaseCount('manual_stock_items', 1);
        $this->assertDatabaseCount('manual_stock_movements', 2);
        $this->assertSame(90000, $item->fresh()->quantity_milli);
    }

    public function test_manual_stock_never_changes_main_products_stock_or_accounting(): void
    {
        $tables = ['products', 'stock_movements', 'accounts', 'ledger_transactions', 'simple_account_books', 'simple_account_entries', 'customer_orders'];
        $before = collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
        $item = $this->createItem();
        $this->post(route('admin.manual-stock.move'), $this->payload($item, 'out', '2'))->assertSessionHasNoErrors();
        $this->post(route('admin.manual-stock.move'), $this->payload($item, 'count', '5'))->assertSessionHasNoErrors();
        foreach ($before as $table => $rows) {
            $this->assertSame($rows, DB::table($table)->orderBy('id')->get()->toJson(), $table);
        }
    }

    public function test_permissions_and_filters(): void
    {
        $item = $this->createItem('0', 'منتج خلص');
        $this->createItem('5', 'منتج موجود');
        $this->get(route('admin.manual-stock.index', ['availability' => 'empty']))->assertOk()->assertViewHas('items', fn ($items) => $items->total() === 1)->assertViewHas('counts', fn ($counts) => $counts['all'] === 2 && $counts['empty'] === 1);
        $this->get(route('admin.manual-stock.index', ['q' => 'موجود']))->assertOk()->assertViewHas('items', fn ($items) => $items->total() === 1);
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'accountant')->value('id'), 'is_active' => true]));
        $this->get(route('admin.manual-stock.index'))->assertForbidden();
        $this->post(route('admin.manual-stock.move'), $this->payload($item, 'in', '1'))->assertForbidden();
        $this->post(route('admin.manual-stock.items.store'), [])->assertForbidden();
    }

    public function test_unit_changes_cannot_reinterpret_existing_history(): void
    {
        $item = $this->createItem();
        $this->post(route('admin.manual-stock.items.update', $item), ['name' => 'اسم مصحح', 'unit' => 'كجم'])->assertSessionHasNoErrors();
        $this->post(route('admin.manual-stock.items.update', $item), ['name' => 'اسم مصحح', 'unit' => 'قطعة'])->assertSessionHasErrors('unit');
        $this->assertSame('كجم', $item->fresh()->unit);
    }
}
