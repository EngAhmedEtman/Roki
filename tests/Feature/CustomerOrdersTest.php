<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CustomerOrder;
use App\Models\Design;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerOrdersTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true, 'role_id' => Role::where('key', 'owner')->value('id')]));
    }

    private function payload(): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'payment_account_id' => Account::firstOrCreate(['name' => 'نقدي التجربة', 'type' => 'cash'])->id, 'customer_name' => 'عميل التجربة', 'phone' => '٠١٠ ١٢٣٤٥٦٧٨', 'alternate_phone' => '', 'address' => 'القاهرة، شارع الاختبار، عقار 1، شقة 2',
            'aramex_code' => '', 'status' => 'new', 'discount' => '12.50', 'shipping' => '70', 'paid' => '200', 'notes' => 'تفاصيل مخصصة',
            'items' => [['title' => 'كارت أزرق', 'quantity' => 100, 'unit_price' => '7.50'], ['title' => 'كارت أخضر', 'quantity' => 50, 'unit_price' => '2.25']]];
    }

    public function test_orders_are_admin_only_and_totals_are_recalculated_with_exact_money_and_automatic_date(): void
    {
        $this->get('/admin/orders')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['is_active' => true, 'role_id' => null]))->get('/admin/orders')->assertForbidden();
        $this->admin();
        $this->post('/admin/orders', $this->payload() + ['total_cents' => 1, 'created_at' => '1990-01-01'])->assertSessionHasNoErrors()->assertRedirect();
        $order = CustomerOrder::firstOrFail();
        $this->assertSame('01012345678', $order->phone);
        $this->assertSame(86250, $order->subtotal_cents);
        $this->assertSame(92000, $order->total_cents);
        $this->assertSame(72000, $order->balance_cents);
        $this->assertSame(today()->format('Y-m-d'), $order->created_at->format('Y-m-d'));
        $this->assertCount(2, $order->items);
        $this->assertSame(1, $order->version);
        $this->assertCount(1, $order->revisions);
        $this->get('/admin/orders/'.$order->id)->assertOk()->assertSee($order->code)->assertSee('الباقي المراد تحصيله')->assertSee('سجل التعديلات');
        $this->get('/admin/orders/'.$order->id.'/edit')->assertOk();
        $this->get('/admin/orders?q='.$order->code)->assertOk()->assertSee('عميل التجربة');
    }

    public function test_images_have_public_links_and_original_pdf_bytes_remain_private_until_explicitly_shared(): void
    {
        Storage::fake('local');
        $this->admin();
        $data = $this->payload();
        $image = UploadedFile::fake()->image('original.png', 1200, 1800);
        $imageBytes = file_get_contents($image->getRealPath());
        $pdfBytes = "%PDF-1.4\n% Original customer PDF unchanged\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n";
        $data['items'][0]['image'] = $image;
        $data['pdfs'] = [UploadedFile::fake()->createWithContent('customer-original.pdf', $pdfBytes)];
        $this->post('/admin/orders', $data)->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $image = $order->attachments()->where('kind', 'image')->firstOrFail();
        $pdf = $order->attachments()->where('kind', 'pdf')->firstOrFail();
        $this->assertSame($imageBytes, Storage::disk('local')->get($image->path));
        $this->assertSame($pdfBytes, Storage::disk('local')->get($pdf->path));
        $this->assertSame(hash('sha256', $pdfBytes), $pdf->sha256);
        $this->assertTrue($image->is_public);
        $this->assertFalse($pdf->is_public);
        $this->assertNull($pdf->customer_order_item_id);
        $download = $this->get(route('admin.orders.files.download', [$order, $pdf]))->assertOk()->assertDownload('customer-original.pdf');
        $this->assertSame($pdfBytes, file_get_contents($download->baseResponse->getFile()->getPathname()));
        $this->get(route('order-files.public', $pdf))->assertNotFound();
        $this->patch(route('admin.orders.files.visibility', [$order, $pdf]), ['is_public' => 1])->assertRedirect();
        $this->app['auth']->forgetGuards();
        $publicImage = $this->get(route('order-files.public', $image))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertEmpty($publicImage->headers->getCookies());
        $this->get(route('order-files.public', $pdf))->assertOk()->assertDownload('customer-original.pdf');
        $this->get(route('admin.orders.show', $order))->assertRedirect('/login');
    }

    public function test_later_aramex_edits_keep_prior_snapshots_and_stale_edits_are_rejected(): void
    {
        $this->admin();
        $this->post('/admin/orders', $this->payload())->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $data = $this->payload();
        $data['version'] = 1;
        $data['aramex_code'] = 'ARAMEX-123';
        $data['status'] = 'shipped';
        $data['items'][0]['id'] = $order->items[0]->id;
        $data['items'][1]['id'] = $order->items[1]->id;
        $this->put('/admin/orders/'.$order->id, $data)->assertSessionHasNoErrors();
        $this->assertSame('ARAMEX-123', $order->fresh()->aramex_code);
        $this->assertSame(2, $order->fresh()->version);
        $this->assertCount(2, $order->revisions()->get());
        $this->assertNull($order->revisions()->where('version', 1)->first()->snapshot['aramex_code']);
        $data['customer_name'] = 'تعديل قديم';
        $this->put('/admin/orders/'.$order->id, $data)->assertSessionHasErrors('version');
        $this->assertSame('عميل التجربة', $order->fresh()->customer_name);
    }

    public function test_invalid_money_and_uploads_cannot_create_partial_orders(): void
    {
        Storage::fake('local');
        $this->admin();
        foreach ([['discount' => '1000'], ['paid' => '9999'], ['shipping' => '-1'], ['paid' => '1.234']] as $change) {
            $this->post('/admin/orders', array_replace($this->payload(), $change))->assertSessionHasErrors();
            $this->assertDatabaseCount('customer_orders', 0);
        }
        $data = $this->payload();
        $badPdf = UploadedFile::fake()->createWithContent('bad.pdf', '<script>alert(1)</script>');
        $data['pdfs'] = [new UploadedFile($badPdf->getRealPath(), 'bad.pdf', null, null, true)];
        $this->post('/admin/orders', $data)->assertSessionHasErrors('pdfs.0');
        $this->assertDatabaseCount('customer_orders', 0);
        $data = $this->payload();
        $data['items'][0]['image'] = UploadedFile::fake()->createWithContent('bad.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->post('/admin/orders', $data)->assertSessionHasErrors('items.0.image');
    }

    public function test_archiving_orders_and_files_is_recoverable_and_file_access_is_scoped_to_its_order(): void
    {
        Storage::fake('local');
        $this->admin();
        $data = $this->payload();
        $data['items'][0]['image'] = UploadedFile::fake()->image('card.jpg');
        $this->post('/admin/orders', $data)->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $file = $order->attachments()->firstOrFail();
        $this->post('/admin/orders', $this->payload())->assertSessionHasNoErrors();
        $other = CustomerOrder::latest('id')->firstOrFail();
        $this->get(route('admin.orders.files.download', [$other, $file]))->assertNotFound();
        $this->delete(route('admin.orders.files.archive', [$order, $file]))->assertRedirect();
        $this->get(route('order-files.public', $file))->assertNotFound();
        Storage::disk('local')->assertExists($file->path);
        $this->post(route('admin.orders.files.restore', [$order, $file->id]))->assertRedirect();
        $this->get(route('order-files.public', $file))->assertOk();
        $this->delete('/admin/orders/'.$order->id)->assertRedirect('/admin/orders');
        $this->assertSoftDeleted($order);
        Storage::disk('local')->assertExists($file->path);
        $this->get('/admin/orders/'.$order->id)->assertNotFound();
        $this->post('/admin/orders/'.$order->id.'/restore')->assertRedirect();
        $this->get('/admin/orders/'.$order->id)->assertOk();
    }

    public function test_catalog_references_are_frozen_and_uploads_survive_removing_an_item(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->admin();
        $source = UploadedFile::fake()->image('catalog.png');
        $bytes = file_get_contents($source->getRealPath());
        Storage::disk('public')->put('designs/catalog.png', $bytes);
        $design = Design::create(['title' => '1000', 'image' => 'designs/catalog.png']);
        $data = $this->payload();
        $data['items'][0]['design_id'] = $design->id;
        unset($data['items'][0]['title']);
        $this->post('/admin/orders', $data)->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $this->assertSame('1000', $order->items[0]->title);
        $file = $order->attachments()->firstOrFail();
        Storage::disk('public')->delete('designs/catalog.png');
        $this->assertSame($bytes, Storage::disk('local')->get($file->path));
        $data['version'] = 1;
        $data['items'] = [['id' => $order->items[1]->id, 'title' => 'كارت أخضر', 'quantity' => 500, 'unit_price' => '2.25']];
        $this->put('/admin/orders/'.$order->id, $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('order_attachments', ['id' => $file->id, 'customer_order_item_id' => null]);
        Storage::disk('local')->assertExists($file->path);
    }

    public function test_image_only_rows_need_no_code_or_name_and_order_pdfs_survive_card_changes(): void
    {
        Storage::fake('local');
        $this->admin();
        $data = $this->payload();
        $data['items'] = [
            ['image' => UploadedFile::fake()->image('blue.png'), 'quantity' => 100, 'unit_price' => '7.50'],
            ['image' => UploadedFile::fake()->image('green.png'), 'quantity' => 50, 'unit_price' => '2.25'],
        ];
        $bytes = "%PDF-1.4\n% full print sheet\n%%EOF";
        $data['pdfs'] = [UploadedFile::fake()->createWithContent('print-sheet-1.pdf', $bytes), UploadedFile::fake()->createWithContent('print-sheet-2.pdf', $bytes)];
        $this->post('/admin/orders', $data)->assertSessionHasNoErrors()->assertRedirect();
        $order = CustomerOrder::firstOrFail();
        $this->assertSame(['blue', 'green'], $order->items->pluck('title')->all());
        $this->assertNull($order->items[0]->design_id);
        $this->assertSame(72000, $order->balance_cents);
        $pdfs = $order->attachments()->where('kind', 'pdf')->get();
        $this->assertCount(2, $pdfs);
        $this->assertTrue($pdfs->every(fn ($pdf) => $pdf->customer_order_item_id === null && ! $pdf->is_public));
        // A legacy file is detached from its former card when the order is saved.
        $pdfs[0]->update(['customer_order_item_id' => $order->items[0]->id]);
        $updated = $this->payload();
        $updated['version'] = 1;
        $updated['items'] = [['id' => $order->items[1]->id, 'quantity' => 500, 'unit_price' => '2.25']];
        $this->put(route('admin.orders.update', $order), $updated)->assertSessionHasNoErrors();
        foreach ($pdfs as $pdf) {
            $this->assertNull($pdf->fresh()->customer_order_item_id);
            $this->assertSame($bytes, Storage::disk('local')->get($pdf->path));
        }
        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('print-sheet-1.pdf')->assertSee('print-sheet-2.pdf')->assertSee('رقم واتساب المطبعة');
        $this->get(route('admin.orders.edit', $order))->assertOk()->assertSee('print-sheet-2.pdf');
    }

    public function test_print_sharing_publishes_only_selected_order_pdfs_and_prepares_a_whatsapp_message(): void
    {
        Storage::fake('local');
        $this->admin();
        $data = $this->payload();
        $data['pdfs'] = [UploadedFile::fake()->createWithContent('sheet-1.pdf', "%PDF-1.4\n%%EOF"), UploadedFile::fake()->createWithContent('sheet-2.pdf', "%PDF-1.4\n%%EOF")];
        $this->post('/admin/orders', $data)->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $pdfs = $order->attachments()->where('kind', 'pdf')->get();
        $this->post('/admin/orders', $this->payload())->assertSessionHasNoErrors();
        $other = CustomerOrder::latest('id')->firstOrFail();
        $this->post(route('admin.orders.print-share', $other), ['printer_phone' => '01012345678', 'files' => [$pdfs[0]->id]])->assertSessionHasErrors('files');
        $this->assertFalse($pdfs[0]->fresh()->is_public);
        $this->post(route('admin.orders.print-share', $order), ['printer_phone' => '01012345678'])->assertSessionHasErrors('files');
        $response = $this->post(route('admin.orders.print-share', $order), ['printer_phone' => '٠١٠ ١٢٣٤٥٦٧٨', 'files' => [$pdfs[0]->id]])->assertSessionHasNoErrors()->assertRedirect();
        $url = $response->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/201012345678?text=', $url);
        $message = rawurldecode(parse_url($url, PHP_URL_QUERY));
        $this->assertStringContainsString(route('order-files.public', $pdfs[0]), $message);
        $this->assertStringNotContainsString($pdfs[1]->id, $message);
        $this->assertStringNotContainsString($order->address, $message);
        $this->assertTrue($pdfs[0]->fresh()->is_public);
        $this->assertFalse($pdfs[1]->fresh()->is_public);
        $this->assertSame(2, $order->fresh()->version);
        $this->assertCount(2, $order->revisions()->get());
        $this->app['auth']->forgetGuards();
        $this->get(route('order-files.public', $pdfs[0]))->assertOk()->assertDownload('sheet-1.pdf');
        $this->get(route('order-files.public', $pdfs[1]))->assertNotFound();
    }

    public function test_designs_and_arbitrary_products_share_one_order_with_independent_quantities_and_prices(): void
    {
        $this->admin();
        $data = $this->payload();
        $data['items'] = [
            ['title' => 'كارت 1013', 'quantity' => 100, 'unit_price' => '7.5'],
            ['kind' => 'product', 'title' => 'شوكولاتة', 'quantity' => 100, 'unit_price' => '3.5'],
            ['kind' => 'product', 'title' => 'فيونكة', 'quantity' => 100, 'unit_price' => '0.5'],
            ['kind' => 'product', 'title' => 'سبحة', 'quantity' => 10, 'unit_price' => '3'],
            ['kind' => 'product', 'title' => 'إضافة خاصة بالعميل', 'quantity' => 4, 'unit_price' => '2.25'],
        ];
        $data['discount'] = '9';
        $data['shipping'] = '50';
        $data['paid'] = '230';
        $this->post('/admin/orders', $data)->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $this->assertSame(118900, $order->subtotal_cents);
        $this->assertSame(123000, $order->total_cents);
        $this->assertSame(100000, $order->balance_cents);
        $this->assertSame('design', $order->items[0]->kind);
        $this->assertSame('كارت', $order->items[0]->unit_label);
        $products = $order->items->where('kind', 'product');
        $this->assertCount(4, $products);
        $this->assertTrue($products->every(fn ($item) => $item->design_id === null && $item->unit_label === 'قطعة'));
        $this->assertSame('product', $order->revisions[0]->snapshot['items'][1]['kind']);
        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('100 كارت')->assertSee('214 قطعة إضافية')->assertSee('1,230 ج.م.')->assertDontSee('1,230.00');
        $this->get(route('admin.orders.edit', $order))->assertOk()->assertSee('إضافة منتج آخر')->assertSee('value="7.5"', false)->assertSee('value="230"', false)->assertDontSee('value="7.50"', false);
        $data['version'] = 1;
        foreach ($data['items'] as $index => &$item) {
            $item['id'] = $order->items[$index]->id;
        }
        unset($item);
        $data['items'][3]['quantity'] = 20;
        $this->put(route('admin.orders.update', $order), $data)->assertSessionHasNoErrors();
        $this->assertSame('product', $order->fresh()->items[3]->kind);
        $this->assertSame(126000, $order->fresh()->total_cents);
        $this->assertSame(10, $order->revisions()->where('version', 1)->first()->snapshot['items'][3]['quantity']);
    }

    public function test_custom_product_requires_its_name_but_no_picture_or_catalog_code(): void
    {
        $this->admin();
        $data = $this->payload();
        $data['discount'] = '0';
        $data['paid'] = '0';
        $data['items'] = [['kind' => 'product', 'quantity' => 1, 'unit_price' => '45']];
        $this->post('/admin/orders', $data)->assertSessionHasErrors('items.0.title');
        $this->assertDatabaseCount('customer_orders', 0);
        $data['items'][0]['title'] = 'منتج حر';
        $this->post('/admin/orders', $data)->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $this->assertSame('product', $order->items[0]->kind);
        $this->assertCount(0, $order->attachments);
        $this->assertSame(11500, $order->total_cents);
    }
}
