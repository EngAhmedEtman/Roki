<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\SimpleOrder;
use App\Models\User;
use App\Services\Orders\SimpleOrderService;
use App\Support\AramexTracking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SimpleOrderListingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
    }

    private function order(array $attributes = []): SimpleOrder
    {
        $order = app(SimpleOrderService::class)->save(['customer_name' => 'عميل المتابعة', 'phone' => '01012345678', 'shipping' => '10', 'discount' => '0', 'extra' => '0', 'deposit' => '5.25', 'idempotency_key' => (string) Str::uuid(), 'items' => [['catalog_key' => 'custom', 'title' => 'كارت', 'quantity' => 2, 'unit_price' => '20']]]);
        $order->update($attributes);

        return $order->refresh();
    }

    public function test_rows_are_the_default_and_view_preference_and_pagination_preserve_filters(): void
    {
        for ($i = 0; $i < 21; $i++) {
            $this->order(['alternate_phone' => '01199999999']);
        }
        $url = route('admin.simple-orders.index');
        $this->get($url)->assertOk()->assertViewHas('viewMode', 'rows')->assertSee('data-order-layout="rows"', false)->assertViewHas('rows', fn ($rows) => $rows->count() === 20 && $rows->total() === 21);
        $this->get($url.'?view=cards&q=01199999999&sort=oldest')->assertOk()->assertViewHas('viewMode', 'cards')->assertViewHas('rows', fn ($rows) => $rows->total() === 21 && str_contains($rows->nextPageUrl(), 'view=cards') && str_contains($rows->nextPageUrl(), 'sort=oldest') && str_contains($rows->nextPageUrl(), 'q=01199999999'));
        $this->get($url)->assertViewHas('viewMode', 'cards');
        $this->get($url.'?view=rows&per_page=50')->assertViewHas('viewMode', 'rows')->assertViewHas('rows', fn ($rows) => $rows->count() === 21);
        $this->get($url)->assertViewHas('viewMode', 'rows');
    }

    public function test_followup_filters_prioritize_pending_orders_and_preserve_legacy_states(): void
    {
        $orders = [];
        foreach (['new', 'at_courier', 'delivered', 'collection_requested', 'collected', 'done', 'cancelled'] as $status) {
            $orders[$status] = $this->order(['status' => $status]);
        }
        $url = route('admin.simple-orders.index');
        $this->get($url.'?followup=undelivered&sort=undelivered_first')->assertOk()->assertViewHas('rows', fn ($rows) => $rows->pluck('id')->all() === [$orders['new']->id, $orders['at_courier']->id]);
        $this->get($url.'?followup=uncollected&sort=uncollected_first')->assertOk()->assertViewHas('rows', fn ($rows) => $rows->pluck('status')->all() === ['collection_requested', 'delivered', 'at_courier', 'new']);
        $this->get($url.'?sort=uncollected_first')->assertOk()->assertViewHas('rows', fn ($rows) => $rows->take(5)->pluck('status')->all() === ['collection_requested', 'delivered', 'at_courier', 'new', 'collected']);
        $this->get($url.'?status=delivered')->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 1)->assertViewHas('statusCounts', fn ($counts) => $counts->sum() === 7);
        $this->get($url.'?status=collection_requested')->assertOk()->assertSee('تم تقديم طلب تحصيل')->assertViewHas('rows', fn ($rows) => $rows->first()->id === $orders['collection_requested']->id);
        $this->get($url.'?status=done')->assertOk()->assertViewHas('rows', fn ($rows) => $rows->first()->id === $orders['done']->id);
    }

    public function test_cairo_date_boundaries_and_delivery_order_are_exact(): void
    {
        $this->order(['created_at' => '2026-12-08 21:59:59']);
        $first = $this->order(['created_at' => '2026-12-08 22:00:00', 'delivery_date' => '2026-12-15']);
        $last = $this->order(['created_at' => '2026-12-09 21:59:59', 'delivery_date' => '2026-12-12']);
        $noDate = $this->order(['created_at' => '2026-12-09 12:00:00']);
        $this->order(['created_at' => '2026-12-09 22:00:00']);
        $this->get(route('admin.simple-orders.index', ['from' => '2026-12-09', 'to' => '2026-12-09', 'sort' => 'delivery_soon']))->assertOk()->assertViewHas('rows', fn ($rows) => $rows->pluck('id')->all() === [$last->id, $first->id, $noDate->id]);
    }

    public function test_invalid_filters_cannot_change_the_query_structure(): void
    {
        foreach (['sort' => 'id desc; drop table simple_orders', 'view' => 'other', 'followup' => 'paid', 'per_page' => '100000', 'from' => '2026-02-30'] as $key => $value) {
            $this->getJson(route('admin.simple-orders.index', [$key => $value]))->assertUnprocessable()->assertJsonValidationErrors($key);
        }
        $this->getJson(route('admin.simple-orders.index', ['from' => '2026-12-09', 'to' => '2026-12-08']))->assertUnprocessable()->assertJsonValidationErrors('to');
    }

    public function test_quick_status_returns_saved_version_and_rejects_concurrent_edits(): void
    {
        $order = $this->order();
        $before = $order->getAttributes();
        $items = DB::table('simple_order_items')->get()->toJson();
        $url = route('admin.simple-orders.status', $order);
        $this->postJson($url, ['status' => 'at_courier', 'version' => 1])->assertOk()->assertJson(['id' => $order->id, 'status' => 'at_courier', 'label' => 'في شركة الشحن', 'version' => 2, 'needs_refresh' => false]);
        $this->postJson($url, ['status' => 'collected', 'version' => 1])->assertConflict()->assertJsonValidationErrors('status');
        $this->postJson($url, ['status' => 'at_courier', 'version' => 1])->assertOk()->assertJsonPath('version', 2);
        $this->assertSame(array_diff_key($before, array_flip(['status', 'version', 'updated_at'])), array_diff_key($order->fresh()->getAttributes(), array_flip(['status', 'version', 'updated_at'])));
        $this->assertSame($items, DB::table('simple_order_items')->get()->toJson());
        $this->assertDatabaseCount('ledger_transactions', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('manual_stock_movements', 0);
        $this->assertDatabaseCount('simple_account_entries', 0);
    }

    public function test_aramex_queries_use_stored_codes_normalize_digits_and_deduplicate_without_side_effects(): void
    {
        $first = $this->order(['aramex_code' => ' ٠٠٥٥٠١٤٩١٣٧٨٥ ']);
        $duplicate = $this->order(['aramex_code' => '0055014913785']);
        $second = $this->order(['aramex_code' => '55014913321']);
        $before = DB::table('simple_orders')->get()->toJson();
        $this->get(route('admin.simple-orders.index'))->assertOk()->assertSee(AramexTracking::url(['0055014913785']));
        $this->get(route('admin.simple-orders.aramex', ['orders' => [$first->id, $duplicate->id, $second->id], 'ShipmentNumber' => 'attacker-code']))->assertRedirect('https://www.aramex.com/eg/ar/track/results?source=aramex&ShipmentNumber=0055014913785,55014913321');
        $this->assertSame($before, DB::table('simple_orders')->get()->toJson());
        $this->assertDatabaseCount('ledger_transactions', 0);
        $this->assertDatabaseCount('simple_account_entries', 0);
        $this->assertDatabaseCount('manual_stock_movements', 0);
    }

    public function test_aramex_splits_more_than_ten_unique_codes_and_validates_selection_and_permissions(): void
    {
        $ids = [];
        for ($i = 0; $i < 12; $i++) {
            $ids[] = $this->order(['aramex_code' => '55014913'.str_pad((string) $i, 3, '0', STR_PAD_LEFT)])->id;
        }
        $url = route('admin.simple-orders.aramex');
        $this->get($url.'?'.http_build_query(['orders' => $ids]))->assertOk()->assertViewHas('groups', fn ($groups) => count($groups) === 2 && count($groups[0]) === 10 && count($groups[1]) === 2);
        $invalid = $this->order(['aramex_code' => '55014913785&ShipmentNumber=other']);
        $this->getJson($url.'?'.http_build_query(['orders' => [$invalid->id]]))->assertUnprocessable()->assertJsonValidationErrors('orders');
        foreach ([[], [$ids[0], $ids[0]], [9999999], array_fill(0, 101, $ids[0])] as $selection) {
            $this->getJson($url.'?'.http_build_query(['orders' => $selection]))->assertUnprocessable();
        }
        $role = Role::create(['key' => 'no-simple-list', 'name' => 'بدون صلاحية', 'permissions' => []]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));
        $this->get(route('admin.simple-orders.index'))->assertForbidden();
        $this->get($url.'?'.http_build_query(['orders' => [$ids[0]]]))->assertForbidden();
    }
}
