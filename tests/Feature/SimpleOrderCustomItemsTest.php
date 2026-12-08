<?php

namespace Tests\Feature;

use App\Models\ManualStockItem;
use App\Models\Role;
use App\Models\SimpleOrder;
use App\Models\User;
use App\Services\IndependentMediaService;
use App\Services\Orders\SimpleOrderService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SimpleOrderCustomItemsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
    }

    private function payload(array $extra = []): array
    {
        return array_replace(['customer_name' => 'أحمد', 'phone' => '01012345678', 'status' => 'new', 'shipping' => '10', 'discount' => '0', 'extra' => '0', 'idempotency_key' => (string) Str::uuid(), 'items' => [['catalog_key' => 'custom', 'title' => 'كروت أحمد', 'quantity' => 100, 'unit_price' => '2.25', 'image' => UploadedFile::fake()->image('ahmed.png', 40, 60)], ['catalog_key' => 'custom', 'title' => 'استيكر', 'quantity' => 50, 'unit_price' => '1']]], $extra);
    }

    private function edit(SimpleOrder $order, array $extra = []): array
    {
        return $this->payload(array_replace(['version' => $order->fresh()->version, 'items' => $order->items()->get()->map(fn ($item) => ['id' => $item->id, 'catalog_key' => $item->catalog_key, 'title' => $item->title, 'quantity' => $item->quantity, 'unit_price' => Money::number($item->unit_price_cents)])->all()], $extra));
    }

    public function test_custom_items_and_customer_designs_stay_with_their_order_only(): void
    {
        $tables = ['manual_stock_items', 'manual_stock_movements', 'products', 'stock_movements', 'accounts', 'ledger_transactions', 'customer_orders', 'simple_account_books', 'simple_account_entries', 'independent_custody_holders', 'independent_custody_entries'];
        $before = collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()]);
        $first = $this->payload();
        $this->post(route('admin.simple-orders.store'), $first)->assertSessionHasNoErrors();
        $second = $this->payload(['customer_name' => 'سارة']);
        $second['items'][0]['image'] = UploadedFile::fake()->image('sara.jpg', 80, 50);
        $this->post(route('admin.simple-orders.store'), $second)->assertSessionHasNoErrors();
        $orders = SimpleOrder::orderBy('id')->get();
        $image = $orders[0]->items()->first()->image_path;
        $this->assertNotSame($image, $orders[1]->items()->first()->image_path);
        $this->assertSame(file_get_contents($first['items'][0]['image']->getRealPath()), Storage::disk('local')->get($image));
        $this->assertSame(28500, $orders[0]->total_cents);
        $this->assertNull($orders[0]->items()->get()[1]->image_path);
        foreach ($before as $table => $value) {
            $this->assertSame($value, DB::table($table)->orderBy('id')->get()->toJson(), $table);
        }
        $this->assertSame([], app(SimpleOrderService::class)->catalog());
        $this->get(route('admin.simple-orders.items.image', [$orders[0], $orders[0]->items()->first()]))->assertOk();
        $this->get(route('admin.simple-orders.items.image', [$orders[1], $orders[0]->items()->first()]))->assertNotFound();
        $this->get(route('admin.simple-orders.index'))->assertOk()->assertSee('كروت أحمد');
        $this->get(route('admin.simple-orders.edit', $orders[0]))->assertOk()->assertSee('كروت أحمد');
    }

    public function test_duplicate_requests_compare_image_contents_and_keep_one_original(): void
    {
        $data = $this->payload();
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('simple_orders', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $data['items'][0]['image'] = UploadedFile::fake()->image('ahmed.png', 100, 100);
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasErrors('items');
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_custom_design_can_be_kept_replaced_and_removed_when_editing(): void
    {
        $this->post(route('admin.simple-orders.store'), $this->payload())->assertSessionHasNoErrors();
        $order = SimpleOrder::firstOrFail();
        $original = $order->items()->first()->image_path;
        $edit = $this->edit($order, ['aramex_code' => 'ARMX-5000']);
        $edit['items'][0]['title'] = 'كروت معدلة';
        $this->post(route('admin.simple-orders.update', $order), $edit)->assertSessionHasNoErrors();
        $this->assertSame($original, $order->items()->first()->image_path);
        $edit = $this->edit($order);
        $edit['items'][0]['image'] = UploadedFile::fake()->image('updated.webp');
        $this->post(route('admin.simple-orders.update', $order), $edit)->assertSessionHasNoErrors();
        $replacement = $order->items()->first()->image_path;
        $this->assertNotSame($original, $replacement);
        Storage::disk('local')->assertExists([$original, $replacement]);
        $edit = $this->edit($order);
        $edit['items'][0]['remove_image'] = 1;
        $this->post(route('admin.simple-orders.update', $order), $edit)->assertSessionHasNoErrors();
        $this->assertNull($order->items()->first()->image_path);
        $this->post(route('admin.simple-orders.update', $order), $this->edit($order))->assertSessionHasNoErrors();
        $this->assertNull($order->items()->first()->image_path);
        $this->assertDatabaseCount('manual_stock_items', 0);
    }

    public function test_ready_items_do_not_copy_catalog_photos_or_accept_design_uploads(): void
    {
        $source = UploadedFile::fake()->image('stock.png');
        $path = app(IndependentMediaService::class)->store($source, 'manual-stock-images');
        $item = ManualStockItem::create(['name' => 'علبة', 'unit' => 'قطعة', 'quantity_milli' => 3000, 'image_path' => $path, 'creation_key' => (string) Str::uuid()]);
        $data = $this->payload(['items' => [['catalog_key' => 'manual:'.$item->id, 'title' => $item->name, 'quantity' => 1, 'unit_price' => '5']]]);
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $order = SimpleOrder::firstOrFail();
        $this->assertNull($order->items()->first()->image_path);
        $this->post(route('admin.simple-orders.update', $order), $this->edit($order))->assertSessionHasNoErrors();
        $this->assertNull($order->items()->first()->image_path);
        $upload = $this->payload(['items' => [['catalog_key' => 'manual:'.$item->id, 'title' => $item->name, 'quantity' => 1, 'unit_price' => '5', 'image' => UploadedFile::fake()->image('customer.png')]]]);
        $this->post(route('admin.simple-orders.store'), $upload)->assertSessionHasErrors('items.0.image');
        $this->assertDatabaseCount('simple_orders', 1);
        $this->assertSame([$path], Storage::disk('local')->allFiles());
        $this->assertSame($path, $item->fresh()->image_path);
        $this->assertSame(3000, $item->fresh()->quantity_milli);
    }

    public function test_invalid_images_and_failed_totals_do_not_write_files_or_orders(): void
    {
        $data = $this->payload();
        $data['items'][0]['image'] = UploadedFile::fake()->createWithContent('design.svg', '<svg/>');
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasErrors('items.0.image');
        $data = $this->payload(['discount' => '99999']);
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasErrors('discount');
        $data = $this->payload();
        $data['items'][0]['remove_image'] = 1;
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasErrors('items.0.image');
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('simple_orders', 0);
    }

    public function test_failed_second_image_rolls_back_the_update_and_retains_previous_original(): void
    {
        $this->post(route('admin.simple-orders.store'), $this->payload())->assertSessionHasNoErrors();
        $order = SimpleOrder::firstOrFail();
        $original = $order->items()->first()->image_path;
        $before = Storage::disk('local')->allFiles();
        $edit = $this->edit($order);
        foreach ($edit['items'] as &$item) {
            $item['image'] = UploadedFile::fake()->image('new.png');
        }
        unset($item);
        $real = new IndependentMediaService;
        $calls = 0;
        $this->partialMock(IndependentMediaService::class, function ($mock) use ($real, &$calls) {
            $mock->shouldReceive('store')->twice()->andReturnUsing(function ($file, $directory) use ($real, &$calls) {
                if (++$calls === 2) {
                    throw new \RuntimeException('Disk unavailable');
                }

                return $real->store($file, $directory);
            });
        });
        try {
            app(SimpleOrderService::class)->save($edit, $order);
            $this->fail('Expected failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Disk unavailable', $exception->getMessage());
        }
        $this->assertSame($before, Storage::disk('local')->allFiles());
        $this->assertSame($original, $order->items()->first()->image_path);
        $this->assertSame(1, $order->fresh()->version);
        $this->assertDatabaseCount('simple_order_items', 2);
    }
}
