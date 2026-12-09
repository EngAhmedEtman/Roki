<?php

namespace Tests\Feature;

use App\Models\IndependentCustodyHolder;
use App\Models\Role;
use App\Models\SimpleAccountBook;
use App\Models\User;
use App\Services\Finance\IndependentCustodyService;
use App\Services\Finance\SimpleAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class IndependentCustodyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Africa/Cairo')->setDate(2026, 12, 7)->setTime(12, 0));
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
        app(SimpleAccountService::class)->open(['opening_cash' => '10000', 'opening_courier' => '0', 'started_on' => '2026-12-01']);
    }

    private function holder(string $name = 'أحمد', string $opening = '1000'): IndependentCustodyHolder
    {
        $this->post(route('admin.independent-custody.holders.store'), ['name' => $name, 'opening_amount' => $opening, 'opened_on' => '2026-12-01', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();

        return IndependentCustodyHolder::where('name', $name)->firstOrFail();
    }

    private function payload(IndependentCustodyHolder $holder, string $type, string $amount, array $extra = []): array
    {
        return array_replace(['holder_id' => $holder->id, 'type' => $type, 'amount' => $amount, 'category' => 'execution', 'occurred_on' => '2026-12-07', 'idempotency_key' => (string) Str::uuid()], $extra);
    }

    public function test_receiving_spending_and_returning_money_are_exact_and_independent_per_person(): void
    {
        $this->get(route('admin.independent-custody.index'))->assertOk()->assertSee('ابدأ بإضافة صاحب العهدة');
        $holder = $this->holder('أحمد', '١٠٠٠٫٥٠');
        $other = $this->holder('محمد', '300');
        foreach ([['grant', '200'], ['expense', '١٥٠٫٢٥'], ['return', '50']] as [$type, $amount]) {
            $this->post(route('admin.independent-custody.store'), $this->payload($holder, $type, $amount))->assertSessionHasNoErrors();
        }
        $summary = app(IndependentCustodyService::class)->summary($holder->id, '2026-12');
        $this->assertSame(['balance' => 100025, 'granted' => 120050, 'expenses' => 15025, 'returned' => 5000], $summary);
        $this->assertSame(30000, app(IndependentCustodyService::class)->summary($other->id, 'all')['balance']);
        $this->assertSame(100025, IndependentCustodyHolder::withBalance()->findOrFail($holder->id)->balance_cents);
        $this->get(route('admin.independent-custody.index', ['holder' => $holder->id]))->assertOk()->assertViewHas('summary', fn ($summary) => $summary['balance'] === 100025);
    }

    public function test_overspending_and_backdated_spending_cannot_use_future_grants(): void
    {
        $holder = $this->holder('أحمد', '0');
        $this->post(route('admin.independent-custody.store'), $this->payload($holder, 'grant', '500', ['occurred_on' => '2026-12-06']))->assertSessionHasNoErrors();
        foreach (['expense', 'return'] as $type) {
            $this->post(route('admin.independent-custody.store'), $this->payload($holder, $type, '500.01'))->assertSessionHasErrors('amount');
            $this->post(route('admin.independent-custody.store'), $this->payload($holder, $type, '100', ['occurred_on' => '2026-12-05']))->assertSessionHasErrors('amount');
        }
        $this->assertDatabaseCount('independent_custody_entries', 1);
    }

    public function test_duplicate_requests_do_not_duplicate_money_and_conflicting_replays_fail(): void
    {
        $data = ['name' => 'أحمد', 'opening_amount' => '1000', 'opened_on' => '2026-12-01', 'idempotency_key' => (string) Str::uuid()];
        $this->post(route('admin.independent-custody.holders.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.independent-custody.holders.store'), $data)->assertSessionHasNoErrors();
        $holder = IndependentCustodyHolder::firstOrFail();
        $entry = $this->payload($holder, 'expense', '100');
        $this->post(route('admin.independent-custody.store'), $entry)->assertSessionHasNoErrors();
        $this->post(route('admin.independent-custody.store'), $entry)->assertSessionHasNoErrors();
        $this->post(route('admin.independent-custody.store'), array_replace($entry, ['amount' => '200']))->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('independent_custody_holders', 1);
        $this->assertDatabaseCount('independent_custody_entries', 2);
        $this->assertSame(90000, app(IndependentCustodyService::class)->summary($holder->id, 'all')['balance']);
    }

    public function test_voiding_preserves_history_and_cannot_remove_money_already_spent(): void
    {
        $holder = $this->holder();
        $data = $this->payload($holder, 'expense', '300');
        $this->post(route('admin.independent-custody.store'), $data)->assertSessionHasNoErrors();
        $opening = $holder->entries()->where('type', 'opening')->firstOrFail();
        $expense = $holder->entries()->where('type', 'expense')->firstOrFail();
        $this->post(route('admin.independent-custody.void', $opening))->assertSessionHasErrors('amount');
        $this->post(route('admin.independent-custody.void', $expense))->assertSessionHasNoErrors();
        $this->post(route('admin.independent-custody.store'), $data)->assertSessionHasNoErrors();
        $this->assertNotNull($expense->fresh()->voided_at);
        $this->assertSame(100000, app(IndependentCustodyService::class)->summary($holder->id, 'all')['balance']);
    }

    public function test_month_filter_changes_summary_and_ledger_but_not_current_balance(): void
    {
        $holder = $this->holder();
        $this->post(route('admin.independent-custody.store'), $this->payload($holder, 'expense', '100', ['notes' => 'ديسمبر']))->assertSessionHasNoErrors();
        $this->travelTo(now('Africa/Cairo')->setDate(2027, 1, 31));
        $this->post(route('admin.independent-custody.store'), $this->payload($holder, 'expense', '50', ['occurred_on' => '2027-01-31', 'notes' => 'آخر يناير']))->assertSessionHasNoErrors();
        $this->get(route('admin.independent-custody.index', ['holder' => $holder->id, 'month' => '2027-01', 'tab' => 'history']))->assertOk()->assertSee('آخر يناير')->assertViewHas('summary', fn ($summary) => $summary['expenses'] === 5000 && $summary['balance'] === 85000);
    }

    public function test_invalid_money_categories_dates_and_unauthorized_access_are_rejected(): void
    {
        $holder = $this->holder();
        foreach (['0', '-1', '1.234', 'abc'] as $amount) {
            $this->post(route('admin.independent-custody.store'), $this->payload($holder, 'expense', $amount))->assertSessionHasErrors('amount');
        }
        $this->post(route('admin.independent-custody.store'), $this->payload($holder, 'expense', '10', ['category' => 'invalid']))->assertSessionHasErrors('category');
        $this->post(route('admin.independent-custody.store'), $this->payload($holder, 'grant', '10', ['occurred_on' => '2026-11-30']))->assertSessionHasErrors('occurred_on');
        $this->post(route('admin.independent-custody.store'), $this->payload($holder, 'grant', '10', ['occurred_on' => '2026-12-08']))->assertSessionHasErrors('occurred_on');
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'accountant')->value('id'), 'is_active' => true]));
        $this->get(route('admin.independent-custody.index'))->assertForbidden();
        $this->post(route('admin.independent-custody.store'), $this->payload($holder, 'grant', '10'))->assertForbidden();
    }

    public function test_custody_links_simple_accounts_and_preserves_the_old_system_stock_and_orders(): void
    {
        $tables = ['accounts', 'ledger_transactions', 'custody_counts', 'custody_remittances', 'products', 'stock_movements', 'manual_stock_items', 'manual_stock_movements', 'customer_orders', 'simple_orders'];
        $before = collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()]);
        $holder = $this->holder();
        $this->post(route('admin.independent-custody.store'), $this->payload($holder, 'expense', '100'))->assertSessionHasNoErrors();
        foreach ($before as $table => $value) {
            $this->assertSame($value, DB::table($table)->orderBy('id')->get()->toJson(), $table);
        }
        $this->assertDatabaseCount('simple_account_entries', 2);
        $summary = app(SimpleAccountService::class)->summary(SimpleAccountBook::findOrFail(1));
        $this->assertSame(900000, $summary['cash']);
        $this->assertSame(10000, $summary['expenses']);
    }
}
