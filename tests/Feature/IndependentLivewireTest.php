<?php

namespace Tests\Feature;

use App\Livewire\Independent\Accounts;
use App\Livewire\Independent\Custody;
use App\Livewire\Independent\OrderDetails;
use App\Livewire\Independent\OrderEditor;
use App\Livewire\Independent\Orders;
use App\Livewire\Independent\Stock;
use App\Models\IndependentCustodyHolder;
use App\Models\ManualStockItem;
use App\Models\Role;
use App\Models\SimpleAccountBook;
use App\Models\SimpleAccountEntry;
use App\Models\SimpleOrder;
use App\Models\User;
use App\Services\Finance\IndependentCustodyService;
use App\Services\Finance\SimpleAccountService;
use App\Services\Orders\SimpleOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class IndependentLivewireTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Africa/Cairo')->setDate(2026, 12, 9)->setTime(12, 0));
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
        Storage::fake('local');
        app(SimpleAccountService::class)->open(['opening_cash' => '100', 'opening_courier' => '5000', 'started_on' => '2026-12-01']);
    }

    private function holder(): IndependentCustodyHolder
    {
        return app(IndependentCustodyService::class)->createHolder(['name' => 'أحمد', 'opening_amount' => '0', 'opened_on' => '2026-12-01', 'idempotency_key' => (string) Str::uuid()]);
    }

    private function summary(): array
    {
        return app(SimpleAccountService::class)->summary(SimpleAccountBook::findOrFail(1));
    }

    private function orderPayload(): array
    {
        return ['customer_name' => 'عميل لايف واير', 'phone' => '٠١٠١٢٣٤٥٦٧٨', 'shipping' => '10', 'discount' => '0', 'extra' => '0', 'deposit' => '5.25', 'idempotency_key' => (string) Str::uuid(), 'items' => [['catalog_key' => 'custom', 'title' => 'كارت', 'quantity' => '٢', 'unit_price' => '20.10']]];
    }

    public function test_livewire_grants_allow_negative_cash_and_expenses_and_returns_stay_exact(): void
    {
        $holder = $this->holder();
        $component = Livewire::test(Accounts::class)->call('openMovement', 'custody_grant')->set('form.holder_id', (string) $holder->id)->set('form.amount', '٢٥٠٫٢٥')->call('save')->assertHasNoErrors();
        $this->assertSame(-15025, $this->summary()['cash']);
        $this->assertSame(25025, $this->summary()['custody']);
        $component->call('openMovement', 'expense')->set('form.payment_source', 'custody:'.$holder->id)->set('form.amount', '125.25')->call('save')->assertHasNoErrors();
        $this->assertSame(-15025, $this->summary()['cash']);
        $this->assertSame(12525, $this->summary()['expenses']);
        $component->call('openMovement', 'custody_return')->set('form.holder_id', (string) $holder->id)->set('form.amount', '125')->call('save')->assertHasNoErrors();
        $this->assertSame(-2525, $this->summary()['cash']);
        $this->assertSame(0, $this->summary()['custody']);
        $return = SimpleAccountEntry::where('type', 'custody_return')->firstOrFail();
        $component->call('voidEntry', $return->id)->assertHasNoErrors();
        $this->assertSame(-15025, $this->summary()['cash']);
        $this->assertSame(12500, $this->summary()['custody']);
    }

    public function test_custody_initial_grant_and_rename_use_the_same_validators_and_allow_overdraft(): void
    {
        $component = Livewire::test(Custody::class)->call('openHolder')->set('form.name', 'عهدة أولى')->set('form.opening_amount', '300')->call('save')->assertHasNoErrors();
        $holder = IndependentCustodyHolder::firstOrFail();
        $this->assertSame(-20000, $this->summary()['cash']);
        $component->call('openHolder', $holder->id)->set('form.name', 'الاسم الجديد')->call('save')->assertHasNoErrors();
        $this->assertSame('الاسم الجديد', $holder->fresh()->name);
        $this->assertDatabaseCount('simple_account_entries', 1);
        $component->call('openMovement', 'expense', $holder->id)->set('form.amount', '301')->call('save')->assertHasErrors('amount');
        $this->assertSame('301', $component->get('form')['amount']);
        $this->assertSame(30000, $this->summary()['custody']);
    }

    public function test_stock_livewire_creation_upload_moves_and_stale_counts_are_safe(): void
    {
        $component = Livewire::test(Stock::class)->call('openItem')->set('form.name', 'ورق جديد')->set('form.unit', 'ورقة')->set('form.opening_quantity', '1000.25')->set('image', UploadedFile::fake()->image('design.png'))->call('save')->assertHasNoErrors();
        $item = ManualStockItem::firstOrFail();
        Storage::disk('local')->assertExists($item->image_path);
        $component->call('openMovement', 'count', $item->id);
        $this->assertSame('1000.25', $component->get('form')['quantity']);
        $component->set('form.quantity', '1000.5')->call('save')->assertHasNoErrors();
        $this->assertSame(1000500, $item->fresh()->quantity_milli);
        $component->call('openMovement', 'out', $item->id)->set('form.quantity', '1001')->call('save')->assertHasErrors('quantity');
        $this->assertSame(10000, $this->summary()['cash']);
    }

    public function test_livewire_order_uploads_keep_private_originals_and_stale_edits_cannot_overwrite_status(): void
    {
        $payload = $this->orderPayload();
        $editor = Livewire::test(OrderEditor::class)->set('uploads.images.0', UploadedFile::fake()->image('card.png'))->set('uploads.pdfs.0', UploadedFile::fake()->createWithContent('print.pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF"))->call('saveOrder', $payload)->assertHasNoErrors();
        $order = SimpleOrder::with(['items', 'attachments'])->firstOrFail();
        $this->assertSame(5020, $order->total_cents);
        $this->assertSame(525, $order->deposit_cents);
        Storage::disk('local')->assertExists($order->items->first()->image_path);
        Storage::disk('local')->assertExists($order->attachments->first()->path);
        Livewire::test(OrderDetails::class, ['orderId' => $order->id])->call('changeStatus', 'collection_requested', 1)->assertHasNoErrors();
        $edit = array_replace($payload, ['version' => 1, 'deposit' => '0']);
        Livewire::test(OrderEditor::class, ['orderId' => $order->id])->call('saveOrder', $edit)->assertHasErrors('version');
        $this->assertSame(525, $order->fresh()->deposit_cents);
        $this->assertSame('collection_requested', $order->fresh()->status);
        $this->assertDatabaseCount('simple_account_entries', 0);
    }

    public function test_private_livewire_files_survive_storage_for_metadata_and_replayed_saves(): void
    {
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF";
        Storage::disk('local')->put('livewire-tmp/print.pdf', $pdf);
        $file = new TemporaryUploadedFile('print.pdf', 'local');
        $payload = $this->orderPayload();
        $payload['items'][0]['quantity'] = '2';
        $payload['pdfs'] = [$file];
        $service = app(SimpleOrderService::class);
        $order = $service->save($payload);
        $attachment = $order->attachments()->firstOrFail();
        $this->assertSame(hash('sha256', $pdf), $attachment->sha256);
        $this->assertSame(strlen($pdf), $attachment->size);
        Storage::disk('local')->assertExists('livewire-tmp/print.pdf');
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertSame($order->id, $service->save($payload)->id);
        $this->assertDatabaseCount('simple_order_attachments', 1);
    }

    public function test_order_filters_status_and_catalog_creation_use_livewire_without_stock_or_cash_side_effects(): void
    {
        Livewire::test(OrderEditor::class)->call('saveOrder', $this->orderPayload())->assertHasNoErrors();
        $order = SimpleOrder::firstOrFail();
        $listing = Livewire::test(Orders::class)->set('filterForm.followup', 'uncollected')->set('filterForm.sort', 'uncollected_first')->call('applyFilters')->assertHasNoErrors()->assertViewHas('rows', fn ($rows) => $rows->total() === 1);
        $listing->call('changeStatus', $order->id, 'collected', 1)->assertHasNoErrors()->assertViewHas('rows', fn ($rows) => $rows->total() === 0);
        Livewire::test(OrderEditor::class)->call('createCatalog', ['name' => 'علبة', 'unit' => 'قطعة', 'opening_quantity' => '999', 'idempotency_key' => (string) Str::uuid()]);
        $this->assertSame(0, ManualStockItem::firstOrFail()->quantity_milli);
        $this->assertDatabaseCount('manual_stock_movements', 0);
        $this->assertDatabaseCount('ledger_transactions', 0);
        $this->assertDatabaseCount('simple_account_entries', 0);
    }

    public function test_livewire_rechecks_permissions_for_actions_including_cross_module_custody(): void
    {
        $holder = $this->holder();
        $role = Role::create(['key' => 'lw-simple-only', 'name' => 'حسابات فقط', 'permissions' => ['simple_accounts.manage']]);
        $user = User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
        $this->actingAs($user);
        Livewire::test(Accounts::class)->call('openMovement', 'custody_grant')->assertForbidden();
        Livewire::test(Custody::class)->assertForbidden();
        Livewire::test(Stock::class)->assertForbidden();
        Livewire::test(OrderEditor::class)->assertForbidden();
        Livewire::test(Accounts::class)->call('openMovement', 'expense')->set('form.amount', '10')->set('form.payment_source', 'custody:'.$holder->id)->call('save')->assertForbidden();
        $this->assertDatabaseCount('simple_account_entries', 0);
    }
}
