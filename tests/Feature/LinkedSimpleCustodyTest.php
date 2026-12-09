<?php

namespace Tests\Feature;

use App\Models\IndependentCustodyEntry;
use App\Models\IndependentCustodyHolder;
use App\Models\Role;
use App\Models\SimpleAccountBook;
use App\Models\SimpleAccountEntry;
use App\Models\User;
use App\Services\Finance\IndependentCustodyService;
use App\Services\Finance\SimpleAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LinkedSimpleCustodyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Africa/Cairo')->setDate(2026, 12, 9)->setTime(12, 0));
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
        app(SimpleAccountService::class)->open(['opening_cash' => '1000', 'opening_courier' => '5000', 'started_on' => '2026-12-01']);
    }

    private function holder(string $name = 'أحمد'): IndependentCustodyHolder
    {
        return app(IndependentCustodyService::class)->createHolder(['name' => $name, 'opening_amount' => '0', 'opened_on' => '2026-12-01', 'idempotency_key' => (string) Str::uuid()]);
    }

    private function payload(string $type, string $amount, array $extra = []): array
    {
        return array_replace(['type' => $type, 'amount' => $amount, 'category' => 'execution', 'occurred_on' => '2026-12-09', 'idempotency_key' => (string) Str::uuid()], $extra);
    }

    private function balances(): array
    {
        $summary = app(SimpleAccountService::class)->summary(SimpleAccountBook::findOrFail(1));

        return array_intersect_key($summary, array_flip(['cash', 'custody', 'income', 'expenses', 'courier']));
    }

    public function test_grant_custody_expense_and_return_conserve_money_without_double_counting(): void
    {
        $holder = $this->holder();
        $custody = route('admin.independent-custody.store');
        $this->post($custody, $this->payload('grant', '٣٠٠٫٢٥', ['holder_id' => $holder->id]))->assertSessionHasNoErrors();
        $this->assertSame(['cash' => 69975, 'courier' => 500000, 'income' => 0, 'expenses' => 0, 'custody' => 30025], $this->balances());
        $expense = $this->payload('expense', '١٢٥٫٢٥', ['payment_source' => 'custody:'.$holder->id, 'notes' => 'طباعة من العهدة']);
        $this->post(route('admin.simple-accounts.store'), $expense)->assertSessionHasNoErrors();
        $this->assertSame(69975, $this->balances()['cash']);
        $this->assertSame(17500, $this->balances()['custody']);
        $this->assertSame(12525, $this->balances()['expenses']);
        $this->post($custody, $this->payload('return', '175', ['holder_id' => $holder->id]))->assertSessionHasNoErrors();
        $this->assertSame(87475, $this->balances()['cash']);
        $this->assertSame(0, $this->balances()['custody']);
        $this->assertSame(0, $this->balances()['income']);
        $this->post(route('admin.simple-accounts.store'), $this->payload('expense', '20.05', ['payment_source' => 'cash']))->assertSessionHasNoErrors();
        $this->assertSame(85470, $this->balances()['cash']);
        $this->assertSame(14530, $this->balances()['expenses']);
        $this->assertDatabaseCount('simple_account_entries', 4);
        $this->assertDatabaseCount('independent_custody_entries', 3);
        $this->get(route('admin.simple-accounts.index'))->assertOk()->assertSee('عهدة أحمد')->assertSee('الخزنة الرئيسية')->assertSee('المصدر / الجهة');
    }

    public function test_creating_a_person_with_initial_money_is_a_funded_transfer_once(): void
    {
        $data = ['name' => 'عهدة أولى', 'opening_amount' => '250.50', 'opened_on' => '2026-12-01', 'idempotency_key' => (string) Str::uuid()];
        $url = route('admin.independent-custody.holders.store');
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->assertSame(74950, $this->balances()['cash']);
        $this->assertSame(25050, $this->balances()['custody']);
        $this->assertSame(0, $this->balances()['expenses']);
        $this->assertDatabaseCount('simple_account_entries', 1);
        $this->post($url, array_replace($data, ['name' => 'أكبر من الخزنة', 'opening_amount' => '1000', 'idempotency_key' => (string) Str::uuid()]))->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('independent_custody_holders', 1);
        $this->assertDatabaseCount('independent_custody_entries', 1);
    }

    public function test_both_pages_share_idempotency_and_changed_sources_cannot_reuse_a_request(): void
    {
        $holder = $this->holder();
        $grant = $this->payload('grant', '300', ['holder_id' => $holder->id]);
        $this->post(route('admin.independent-custody.store'), $grant)->assertSessionHasNoErrors();
        $this->post(route('admin.simple-accounts.store'), array_replace($grant, ['type' => 'custody_grant']))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('simple_account_entries', 1);
        $cash = $this->payload('expense', '25', ['payment_source' => 'cash']);
        $url = route('admin.simple-accounts.store');
        $this->post($url, $cash)->assertSessionHasNoErrors();
        $this->post($url, array_replace($cash, ['payment_source' => 'custody:'.$holder->id]))->assertSessionHasErrors('amount');
        $custody = $this->payload('expense', '50', ['payment_source' => 'custody:'.$holder->id]);
        $this->post($url, $custody)->assertSessionHasNoErrors();
        $this->post($url, $custody)->assertSessionHasNoErrors();
        $this->post($url, array_replace($custody, ['payment_source' => 'cash']))->assertSessionHasErrors('amount');
        $other = $this->holder('محمد');
        $this->post($url, array_replace($custody, ['payment_source' => 'custody:'.$other->id]))->assertSessionHasErrors('amount');
        $this->assertSame(67500, $this->balances()['cash']);
        $this->assertSame(25000, $this->balances()['custody']);
        $this->assertSame(7500, $this->balances()['expenses']);
        $this->assertDatabaseCount('simple_account_entries', 3);
        $this->assertDatabaseCount('independent_custody_entries', 2);
    }

    public function test_voiding_from_either_page_updates_both_sides_and_replay_cannot_restore_money(): void
    {
        $holder = $this->holder();
        $grant = $this->payload('grant', '300', ['holder_id' => $holder->id]);
        $this->post(route('admin.independent-custody.store'), $grant)->assertSessionHasNoErrors();
        $expense = $this->payload('expense', '100', ['holder_id' => $holder->id]);
        $this->post(route('admin.independent-custody.store'), $expense)->assertSessionHasNoErrors();
        $grantEntry = SimpleAccountEntry::where('type', 'custody_grant')->firstOrFail();
        $expenseEntry = SimpleAccountEntry::where('type', 'expense')->firstOrFail();
        $this->post(route('admin.simple-accounts.void', $grantEntry))->assertSessionHasErrors('amount');
        $this->assertNull($grantEntry->fresh()->voided_at);
        $this->post(route('admin.simple-accounts.void', $expenseEntry))->assertSessionHasNoErrors();
        $this->assertNotNull($expenseEntry->fresh()->custodyEntry->voided_at);
        $this->post(route('admin.independent-custody.store'), $expense)->assertSessionHasNoErrors();
        $this->assertSame(0, $this->balances()['expenses']);
        $this->assertSame(30000, $this->balances()['custody']);
        $this->post(route('admin.independent-custody.void', $grantEntry->custodyEntry))->assertSessionHasNoErrors();
        $this->post(route('admin.simple-accounts.void', $grantEntry))->assertSessionHasNoErrors();
        $this->assertNotNull($grantEntry->fresh()->voided_at);
        $this->assertSame(100000, $this->balances()['cash']);
        $this->assertSame(0, $this->balances()['custody']);
        $this->post(route('admin.independent-custody.store'), $grant)->assertSessionHasNoErrors();
        $this->assertSame(100000, $this->balances()['cash']);
    }

    public function test_insufficient_and_backdated_operations_roll_back_both_histories(): void
    {
        $holder = $this->holder();
        $url = route('admin.independent-custody.store');
        $this->post($url, $this->payload('grant', '1000.01', ['holder_id' => $holder->id]))->assertSessionHasErrors('amount');
        $this->post($url, $this->payload('grant', '100', ['holder_id' => $holder->id, 'occurred_on' => '2026-12-06']))->assertSessionHasNoErrors();
        foreach (['expense', 'return'] as $type) {
            $this->post($url, $this->payload($type, '100.01', ['holder_id' => $holder->id]))->assertSessionHasErrors('amount');
            $this->post($url, $this->payload($type, '50', ['holder_id' => $holder->id, 'occurred_on' => '2026-12-05']))->assertSessionHasErrors('amount');
        }
        $this->assertDatabaseCount('simple_account_entries', 1);
        $this->assertDatabaseCount('independent_custody_entries', 1);
        $this->assertSame(90000, $this->balances()['cash']);
        $this->assertSame(10000, $this->balances()['custody']);
    }

    public function test_return_cannot_be_cancelled_after_cash_was_spent_and_funding_cannot_be_removed(): void
    {
        $holder = $this->holder();
        $url = route('admin.simple-accounts.store');
        $this->post($url, $this->payload('income', '500'))->assertSessionHasNoErrors();
        $income = SimpleAccountEntry::where('type', 'income')->firstOrFail();
        $this->post($url, $this->payload('custody_grant', '1500', ['holder_id' => $holder->id]))->assertSessionHasNoErrors();
        $this->post(route('admin.simple-accounts.void', $income))->assertSessionHasErrors('amount');
        $this->post($url, $this->payload('custody_return', '1500', ['holder_id' => $holder->id]))->assertSessionHasNoErrors();
        $returned = SimpleAccountEntry::where('type', 'custody_return')->firstOrFail();
        $this->post($url, $this->payload('expense', '1500', ['payment_source' => 'cash']))->assertSessionHasNoErrors();
        $this->post(route('admin.simple-accounts.void', $returned))->assertSessionHasErrors('amount');
        $this->assertNull($returned->fresh()->voided_at);
        $this->assertNull($returned->fresh()->custodyEntry->voided_at);
        $this->assertSame(0, $this->balances()['cash']);
        $this->assertSame(0, $this->balances()['custody']);
    }

    public function test_funding_uses_money_available_at_the_actual_movement_not_an_earlier_same_day_deficit(): void
    {
        $holder = $this->holder();
        $url = route('admin.simple-accounts.store');
        $this->post($url, $this->payload('expense', '1200', ['payment_source' => 'cash']))->assertSessionHasNoErrors();
        $this->post($url, $this->payload('income', '500'))->assertSessionHasNoErrors();
        $this->post($url, $this->payload('custody_grant', '250', ['holder_id' => $holder->id]))->assertSessionHasNoErrors();
        $this->assertSame(5000, $this->balances()['cash']);
        $this->post($url, $this->payload('custody_return', '100', ['holder_id' => $holder->id]))->assertSessionHasNoErrors();
        $returned = SimpleAccountEntry::where('type', 'custody_return')->firstOrFail();
        $this->post(route('admin.simple-accounts.void', $returned))->assertSessionHasNoErrors();
        $this->assertSame(5000, $this->balances()['cash']);
        $this->assertSame(25000, $this->balances()['custody']);
    }

    public function test_monthly_expenses_and_source_filters_include_custody_once_and_exclude_transfers(): void
    {
        $holder = $this->holder();
        $url = route('admin.simple-accounts.store');
        $this->post($url, $this->payload('custody_grant', '300', ['holder_id' => $holder->id]))->assertSessionHasNoErrors();
        $this->travelTo(now('Africa/Cairo')->setDate(2027, 1, 31));
        $this->post($url, $this->payload('expense', '100', ['payment_source' => 'custody:'.$holder->id, 'occurred_on' => '2027-01-31']))->assertSessionHasNoErrors();
        $this->post($url, $this->payload('custody_return', '200', ['holder_id' => $holder->id, 'occurred_on' => '2027-01-31']))->assertSessionHasNoErrors();
        $index = route('admin.simple-accounts.index');
        $this->get($index.'?month=2026-12')->assertOk()->assertViewHas('period', fn ($period) => $period['expenses'] === 0 && $period['income'] === 0);
        $this->get($index.'?month=2027-01&source=custody')->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 2)->assertViewHas('period', fn ($period) => $period['expenses'] === 10000 && $period['income'] === 0)->assertViewHas('summary', fn ($summary) => $summary['cash'] === 90000);
        $this->get($index.'?month=all&source=cash')->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 1 && $rows->first()->type === 'custody_grant');
    }

    public function test_existing_independent_history_is_imported_without_changing_cash_or_losing_voids(): void
    {
        $holder = $this->holder();
        $migration = require base_path('database/migrations/2026_12_14_000001_link_custody_to_simple_accounts.php');
        $migration->down();
        foreach ([['grant', 30000, null], ['expense', 5000, null], ['expense', 1000, now()], ['return', 10000, null]] as [$type, $amount, $voided]) {
            IndependentCustodyEntry::create(['independent_custody_holder_id' => $holder->id, 'idempotency_key' => (string) Str::uuid(), 'type' => $type, 'amount_cents' => $amount, 'category' => $type === 'expense' ? 'other' : null, 'occurred_on' => '2026-12-09', 'voided_at' => $voided]);
        }
        $migration->up();
        $this->assertSame(100000, $this->balances()['cash']);
        $this->assertSame(15000, $this->balances()['custody']);
        $this->assertSame(5000, $this->balances()['expenses']);
        $this->assertDatabaseCount('simple_account_entries', 4);
        $this->assertSame(4, SimpleAccountEntry::where('is_legacy_custody', true)->count());
        $this->get(route('admin.simple-accounts.index'))->assertOk()->assertSee('سابقة للربط');
        $this->post(route('admin.simple-accounts.store'), $this->payload('custody_return', '150', ['holder_id' => $holder->id]))->assertSessionHasNoErrors();
        $this->assertSame(115000, $this->balances()['cash']);
        $this->assertSame(0, $this->balances()['custody']);
    }

    public function test_linked_operations_require_both_permissions_and_forged_source_flags_are_ignored(): void
    {
        $holder = $this->holder();
        $this->post(route('admin.simple-accounts.store'), $this->payload('custody_grant', '100', ['holder_id' => $holder->id, 'is_legacy_custody' => true]))->assertSessionHasNoErrors();
        $grant = SimpleAccountEntry::firstOrFail();
        $this->assertFalse($grant->is_legacy_custody);
        $role = Role::create(['key' => 'only-simple-accounts', 'name' => 'حسابات فقط', 'permissions' => ['simple_accounts.manage']]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));
        $url = route('admin.simple-accounts.store');
        $this->post($url, $this->payload('expense', '10', ['payment_source' => 'custody:'.$holder->id]))->assertForbidden();
        $this->post($url, $this->payload('custody_grant', '10', ['holder_id' => $holder->id]))->assertForbidden();
        $this->post(route('admin.simple-accounts.void', $grant))->assertForbidden();
        $this->get(route('admin.simple-accounts.index'))->assertOk()->assertDontSee('value="custody:'.$holder->id.'"', false);
        $role->update(['permissions' => ['independent_custody.manage']]);
        $this->actingAs(auth()->user()->fresh());
        $this->post(route('admin.independent-custody.store'), $this->payload('grant', '10', ['holder_id' => $holder->id]))->assertForbidden();
        $this->post(route('admin.independent-custody.void', $grant->custodyEntry))->assertForbidden();
        $this->assertSame(90000, $this->balances()['cash']);
        $this->assertSame(10000, $this->balances()['custody']);
    }
}
