<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\LedgerTransaction;
use App\Models\Role;
use App\Models\SimpleAccountBook;
use App\Models\SimpleAccountEntry;
use App\Models\User;
use App\Services\Finance\LedgerService;
use App\Services\Finance\SimpleAccountService;
use App\Support\CairoDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SimpleAccountsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Africa/Cairo')->setDate(2026, 12, 6)->setTime(12, 0));
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
    }

    private function open(string $cash = '1000', string $courier = '5000'): void
    {
        $this->post(route('admin.simple-accounts.open'), ['opening_cash' => $cash, 'opening_courier' => $courier, 'started_on' => '2026-12-01'])->assertSessionHasNoErrors()->assertRedirect(route('admin.simple-accounts.index'));
    }

    private function payload(string $type = 'income', string $amount = '100', array $extra = []): array
    {
        return array_replace(['type' => $type, 'amount' => $amount, 'occurred_on' => CairoDate::today(), 'idempotency_key' => (string) Str::uuid()], $extra);
    }

    private function record(string $type, string $amount, array $extra = []): void
    {
        $this->post(route('admin.simple-accounts.store'), $this->payload($type, $amount, $extra))->assertSessionHasNoErrors()->assertRedirect(route('admin.simple-accounts.index'));
    }

    private function summary(): array
    {
        return app(SimpleAccountService::class)->summary(SimpleAccountBook::findOrFail(1));
    }

    public function test_opening_screen_and_initialized_screen_render_in_the_existing_shell(): void
    {
        $this->get(route('admin.simple-accounts.index'))->assertOk()->assertSee('ابدأ برصيدك الحالي')->assertSee('الحسابات المبسطة');
        $this->open('0', '0');
        $this->get(route('admin.simple-accounts.index'))->assertOk()->assertSee('سجّل حركة جديدة')->assertSee('لسه مفيش حركات')->assertDontSee('ابدأ برصيدك الحالي');
    }

    public function test_partial_collection_moves_money_without_counting_it_as_income(): void
    {
        $this->open();
        $this->record('courier_collection', '3000');
        $this->assertSame(400000, $this->summary()['cash']);
        $this->assertSame(200000, $this->summary()['courier']);
        $this->assertSame(0, $this->summary()['income']);
        $this->assertSame(300000, $this->summary()['collected']);
        $this->record('courier_collection', '2000');
        $this->assertSame(600000, $this->summary()['cash']);
        $this->assertSame(0, $this->summary()['courier']);
    }

    public function test_income_categorized_expenses_and_new_dues_use_exact_arabic_money(): void
    {
        $this->open('١٠٠٠٫٥٠', '٥٠٠٠');
        $this->record('income', '١٢٣٫٤٥', ['category' => 'advertising']);
        $this->assertNull(SimpleAccountEntry::latest('id')->first()->category);
        $this->record('expense', '٢٠٫١٠', ['category' => 'advertising']);
        $this->record('expense', '30.20', ['category' => 'monthly']);
        $this->record('expense', '40.30', ['category' => 'execution', 'notes' => 'شوكولاتة وطباعة']);
        $this->record('courier_due', '500.25');
        $summary = $this->summary();
        $this->assertSame(103335, $summary['cash']);
        $this->assertSame(550025, $summary['courier']);
        $this->assertSame(9060, $summary['expenses']);
        $this->assertSame(['advertising' => 2010, 'execution' => 4030, 'monthly' => 3020], $summary['categories']->map(fn ($value) => (int) $value)->sortKeys()->all());
        $this->get(route('admin.simple-accounts.index'))->assertOk()->assertSee('شوكولاتة وطباعة');
    }

    public function test_new_accounting_leaves_legacy_accounts_and_ledger_untouched(): void
    {
        $account = Account::create(['name' => 'حساب قديم', 'type' => 'cash']);
        app(LedgerService::class)->record('opening_balance', ['to_account_id' => $account->id, 'amount_cents' => 123456, 'occurred_on' => '2026-12-01']);
        $legacyRows = LedgerTransaction::orderBy('id')->get()->toArray();
        $legacyAccounts = Account::orderBy('id')->get()->toArray();
        $this->open();
        $this->record('income', '500');
        $this->record('expense', '200', ['category' => 'execution']);
        $this->record('courier_due', '700');
        $this->record('courier_collection', '3000');
        $entry = SimpleAccountEntry::where('type', 'expense')->firstOrFail();
        $this->post(route('admin.simple-accounts.void', $entry))->assertSessionHasNoErrors();
        $this->assertSame($legacyRows, LedgerTransaction::orderBy('id')->get()->toArray());
        $this->assertSame($legacyAccounts, Account::orderBy('id')->get()->toArray());
    }

    public function test_collection_above_outstanding_rolls_back_completely(): void
    {
        $this->open();
        $this->post(route('admin.simple-accounts.store'), $this->payload('courier_collection', '5000.01'))->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('simple_account_entries', 0);
        $this->assertSame(100000, $this->summary()['cash']);
        $this->assertSame(500000, $this->summary()['courier']);
    }

    public function test_backdated_collection_cannot_use_later_dues(): void
    {
        $this->open('0', '0');
        $this->record('courier_due', '5000', ['occurred_on' => '2026-12-05']);
        $this->post(route('admin.simple-accounts.store'), $this->payload('courier_collection', '3000', ['occurred_on' => '2026-12-04']))->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('simple_account_entries', 1);
    }

    public function test_duplicate_submissions_are_idempotent_and_conflicting_replays_fail(): void
    {
        $this->open();
        $data = $this->payload('courier_collection', '3000');
        for ($i = 0; $i < 2; $i++) {
            $this->post(route('admin.simple-accounts.store'), $data)->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('simple_account_entries', 1);
        $this->assertSame(400000, $this->summary()['cash']);
        $this->post(route('admin.simple-accounts.store'), array_replace($data, ['amount' => '1000']))->assertSessionHasErrors('amount');
        $this->assertSame(400000, $this->summary()['cash']);
    }

    public function test_voiding_collection_restores_both_balances_and_replay_does_not_restore_it(): void
    {
        $this->open();
        $data = $this->payload('courier_collection', '3000');
        $this->post(route('admin.simple-accounts.store'), $data)->assertSessionHasNoErrors();
        $entry = SimpleAccountEntry::firstOrFail();
        for ($i = 0; $i < 2; $i++) {
            $this->post(route('admin.simple-accounts.void', $entry))->assertSessionHasNoErrors();
        }
        $this->post(route('admin.simple-accounts.store'), $data)->assertSessionHasNoErrors();
        $this->assertNotNull($entry->fresh()->voided_at);
        $this->assertDatabaseCount('simple_account_entries', 1);
        $this->assertSame(100000, $this->summary()['cash']);
        $this->assertSame(500000, $this->summary()['courier']);
        $this->assertSame(0, $this->summary()['collected']);
        $this->get(route('admin.simple-accounts.index'))->assertOk()->assertSee('ملغاة');
    }

    public function test_due_cannot_be_voided_when_it_has_already_been_collected(): void
    {
        $this->open('0', '0');
        $this->record('courier_due', '5000');
        $due = SimpleAccountEntry::firstOrFail();
        $this->record('courier_collection', '3000');
        $this->post(route('admin.simple-accounts.void', $due))->assertSessionHasErrors('amount');
        $this->assertNull($due->fresh()->voided_at);
        $this->assertSame(200000, $this->summary()['courier']);
    }

    public function test_invalid_amounts_categories_dates_and_uninitialized_writes_are_rejected(): void
    {
        $this->post(route('admin.simple-accounts.store'), $this->payload())->assertSessionHasErrors('amount');
        $this->open();
        foreach (['0', '-10', '1.234', '1e3', '1000000000000', 'abc'] as $invalid) {
            $this->post(route('admin.simple-accounts.store'), $this->payload('income', $invalid))->assertSessionHasErrors('amount');
        }
        $this->post(route('admin.simple-accounts.store'), $this->payload('expense', '10'))->assertSessionHasErrors('category');
        $this->post(route('admin.simple-accounts.store'), $this->payload('expense', '10', ['category' => 'anything']))->assertSessionHasErrors('category');
        foreach (['2026-11-30', '2026-12-07'] as $date) {
            $this->post(route('admin.simple-accounts.store'), $this->payload('income', '10', ['occurred_on' => $date]))->assertSessionHasErrors('occurred_on');
        }
        $this->assertDatabaseCount('simple_account_entries', 0);
    }

    public function test_opening_cannot_be_overwritten_after_initialization(): void
    {
        $this->open();
        $this->open();
        $this->post(route('admin.simple-accounts.open'), ['opening_cash' => '9999', 'opening_courier' => '0', 'started_on' => '2026-12-01'])->assertSessionHasErrors('opening_cash');
        $this->assertSame(100000, $this->summary()['cash']);
    }

    public function test_filters_and_pagination_do_not_change_overall_balances(): void
    {
        $this->open();
        for ($i = 0; $i < 21; $i++) {
            $this->record('income', '10', ['notes' => 'إيراد '.$i]);
        }
        $this->record('expense', '25', ['category' => 'advertising', 'notes' => 'حملة إعلان']);
        $this->get(route('admin.simple-accounts.index', ['category' => 'advertising']))->assertOk()->assertSee('حملة إعلان')->assertDontSee('إيراد 0')->assertViewHas('summary', fn ($summary) => $summary['cash'] === 118500);
        $this->get(route('admin.simple-accounts.index', ['page' => 2]))->assertOk()->assertViewHas('summary', fn ($summary) => $summary['cash'] === 118500);
    }

    public function test_access_requires_dedicated_permission_and_active_staff(): void
    {
        $owner = auth()->user();
        $role = Role::create(['key' => 'simple-test', 'name' => 'اختبار', 'permissions' => ['accounts.view', 'expenses.create', 'income.create']]);
        $user = User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
        $this->actingAs($user);
        $this->get(route('admin.simple-accounts.index'))->assertForbidden();
        $this->post(route('admin.simple-accounts.open'), [])->assertForbidden();
        $this->post(route('admin.simple-accounts.store'), $this->payload())->assertForbidden();
        $role->update(['permissions' => ['simple_accounts.manage']]);
        $this->actingAs($user->fresh())->get(route('admin.simple-accounts.index'))->assertOk();
        $owner->update(['is_active' => false]);
        $this->actingAs($owner)->get(route('admin.simple-accounts.index'))->assertRedirect(route('login'));
    }
}
