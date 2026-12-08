<?php

namespace Tests\Feature;

use App\Models\ManualStockItem;
use App\Models\Role;
use App\Models\SimpleOrder;
use App\Models\User;
use App\Services\IndependentMediaService;
use App\Services\Inventory\ManualStockService;
use App\Services\Orders\SimpleOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SimpleOrderMediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
    }

    private function item(): ManualStockItem
    {
        return app(ManualStockService::class)->create(['name' => 'تصميم '.Str::uuid(), 'unit' => 'قطعة', 'opening_quantity' => '5', 'idempotency_key' => (string) Str::uuid(), 'image' => UploadedFile::fake()->image('design.png', 40, 60)]);
    }

    private function payload(ManualStockItem $item, array $extra = []): array
    {
        return array_replace(['customer_name' => 'عميل الصور', 'phone' => '01012345678', 'status' => 'new', 'shipping' => '10', 'discount' => '0', 'extra' => '0', 'idempotency_key' => (string) Str::uuid(), 'items' => [['catalog_key' => 'manual:'.$item->id, 'title' => $item->name, 'quantity' => 2, 'unit_price' => '12.50']]], $extra);
    }

    private function pdf(string $name = 'design.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF");
    }

    public function test_original_images_pdfs_and_aramex_are_saved_and_editable_without_other_effects(): void
    {
        $item = $this->item();
        $files = [$this->pdf('تصميم.pdf'), $this->pdf('print.pdf')];
        $data = $this->payload($item, ['pdfs' => $files]);
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $order = SimpleOrder::firstOrFail();
        $this->assertNull($order->aramex_code);
        $line = $order->items()->first();
        $this->assertNull($line->image_path);
        // Historical order photos remain intact when editing earlier records.
        $line->update(['image_path' => $item->image_path]);
        $this->assertSame(5000, $item->fresh()->quantity_milli);
        $this->assertDatabaseCount('ledger_transactions', 0);
        $this->assertDatabaseCount('customer_orders', 0);
        $this->assertDatabaseCount('manual_stock_movements', 1);
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('simple_order_attachments', 2);
        $attachment = $order->attachments()->first();
        $this->assertSame(file_get_contents($files[0]->getRealPath()), Storage::disk('local')->get($order->attachments()->where('file_name', 'تصميم.pdf')->first()->path));
        $download = $this->get(route('admin.simple-orders.attachments.download', [$order, $attachment]))->assertOk()->assertDownload();
        $this->assertStringContainsString(rawurlencode($attachment->file_name), $download->headers->get('Content-Disposition'));
        $this->get(route('admin.simple-orders.items.image', [$order, $line]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $zip = $this->get(route('admin.simple-orders.pdfs', $order))->assertOk()->assertDownload($order->code.'-PDFs.zip');
        $archive = new \ZipArchive;
        $path = $zip->baseResponse->getFile()->getPathname();
        $this->assertTrue($archive->open($path));
        $this->assertSame(2, $archive->numFiles);
        $this->assertStringStartsWith('%PDF-', $archive->getFromIndex(0));
        $archive->close();
        unlink($path);
        app(ManualStockService::class)->update($item, ['name' => $item->name, 'unit' => 'قطعة', 'image' => UploadedFile::fake()->image('changed.jpg')]);
        $edit = $this->payload($item, ['version' => 1, 'aramex_code' => 'ARMX-4900', 'items' => [['id' => $line->id, 'catalog_key' => $line->catalog_key, 'title' => $line->title, 'quantity' => 3, 'unit_price' => '12.50']]]);
        $this->post(route('admin.simple-orders.update', $order), $edit)->assertSessionHasNoErrors();
        $this->assertSame('ARMX-4900', $order->fresh()->aramex_code);
        $this->assertSame($line->image_path, $order->items()->first()->image_path);
        Storage::disk('local')->assertExists($line->image_path);
        $this->assertSame(2, $order->attachments()->count());
        $this->get(route('admin.simple-orders.index', ['q' => 'ARMX-4900']))->assertOk()->assertSee('simple-order-card', false)->assertSee('ARMX-4900')->assertSee('PDF (2)');
        $this->get(route('admin.simple-orders.edit', $order))->assertOk()->assertSee('تصميم.pdf');
    }

    public function test_catalog_is_manual_only_and_inline_create_uses_order_permission_without_stock_movement(): void
    {
        $role = Role::create(['key' => 'media-order-only', 'name' => 'أوردرات', 'permissions' => ['simple_orders.manage']]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));
        $data = ['name' => 'تصميم جديد', 'unit' => 'قطعة', 'opening_quantity' => '500', 'idempotency_key' => (string) Str::uuid(), 'image' => UploadedFile::fake()->image('art.webp')];
        $response = $this->postJson(route('admin.simple-orders.catalog.store'), $data)->assertOk()->assertJsonPath('item.title', 'تصميم جديد');
        $this->postJson(route('admin.simple-orders.catalog.store'), $data)->assertOk();
        $item = ManualStockItem::firstOrFail();
        $this->assertSame(0, $item->quantity_milli);
        $this->assertDatabaseCount('manual_stock_items', 1);
        $this->assertDatabaseCount('manual_stock_movements', 0);
        $this->get($response->json('item.image_url'))->assertOk();
        $this->get(route('admin.manual-stock.index'))->assertForbidden();
        $this->post(route('admin.simple-orders.store'), $this->payload($item, ['items' => [['catalog_key' => 'product:999999', 'title' => 'غير مسجل', 'quantity' => 1, 'unit_price' => '1']]]))->assertSessionHasErrors('items.0.catalog_key');
        $this->assertSame(['manual:'.$item->id], array_keys(app(SimpleOrderService::class)->catalog()));
    }

    public function test_existing_legacy_lines_remain_editable_but_cannot_be_added_to_another_order(): void
    {
        $item = $this->item();
        $order = app(SimpleOrderService::class)->save($this->payload($item));
        $line = $order->items()->first();
        $line->update(['catalog_key' => 'product:999999', 'title' => 'منتج قديم']);
        $data = $this->payload($item, ['version' => 1, 'items' => [['id' => $line->id, 'catalog_key' => 'product:999999', 'title' => 'منتج قديم', 'quantity' => 2, 'unit_price' => '15']]]);
        $this->post(route('admin.simple-orders.update', $order), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasErrors('items.0.catalog_key');
    }

    public function test_files_cannot_be_read_or_deleted_through_another_order_and_removal_is_explicit(): void
    {
        $item = $this->item();
        $orders = app(SimpleOrderService::class);
        $first = $orders->save($this->payload($item, ['pdfs' => [$this->pdf()]]));
        $second = $orders->save($this->payload($item));
        $file = $first->attachments()->first();
        $this->get(route('admin.simple-orders.attachments.download', [$second, $file]))->assertNotFound();
        $this->get(route('admin.simple-orders.items.image', [$second, $first->items()->first()]))->assertNotFound();
        $this->post(route('admin.simple-orders.update', $second), $this->payload($item, ['version' => 1, 'remove_attachments' => [$file->id]]))->assertSessionHasErrors('remove_attachments');
        $this->post(route('admin.simple-orders.update', $first), $this->payload($item, ['version' => 1, 'remove_attachments' => [$file->id]]))->assertSessionHasNoErrors();
        $this->assertSame(0, $first->attachments()->count());
        Storage::disk('local')->assertExists($file->path);
        $this->get(route('admin.simple-orders.attachments.download', [$first, $file]))->assertNotFound();
        $this->get(route('admin.simple-orders.pdfs', $first))->assertNotFound();
        auth()->logout();
        $this->get(route('admin.simple-orders.catalog-image', $item))->assertRedirect('/login');
    }

    public function test_invalid_uploads_and_stale_edits_leave_no_files_or_partial_orders(): void
    {
        $item = $this->item();
        $before = Storage::disk('local')->allFiles();
        $this->post(route('admin.simple-orders.store'), $this->payload($item, ['pdfs' => [UploadedFile::fake()->createWithContent('fake.pdf', 'This is not a PDF')]]))->assertSessionHasErrors('pdfs.0');
        $this->postJson(route('admin.simple-orders.catalog.store'), ['name' => 'bad', 'unit' => 'قطعة', 'idempotency_key' => (string) Str::uuid(), 'image' => UploadedFile::fake()->createWithContent('bad.svg', '<svg></svg>')])->assertUnprocessable()->assertJsonValidationErrors('image');
        $order = app(SimpleOrderService::class)->save($this->payload($item));
        $this->post(route('admin.simple-orders.update', $order), $this->payload($item, ['version' => 9, 'pdfs' => [$this->pdf()]]))->assertSessionHasErrors('version');
        $this->assertSame($before, Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('simple_order_attachments', 0);
        $this->assertDatabaseCount('simple_orders', 1);
    }

    public function test_storage_failure_rolls_back_order_and_removes_files_already_written(): void
    {
        $item = $this->item();
        $before = Storage::disk('local')->allFiles();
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
            app(SimpleOrderService::class)->save($this->payload($item, ['pdfs' => [$this->pdf(), $this->pdf('second.pdf')]]));
            $this->fail('Expected storage failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Disk unavailable', $exception->getMessage());
        }
        $this->assertSame($before, Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('simple_orders', 0);
        $this->assertDatabaseCount('simple_order_items', 0);
        $this->assertDatabaseCount('simple_order_attachments', 0);
    }
}
