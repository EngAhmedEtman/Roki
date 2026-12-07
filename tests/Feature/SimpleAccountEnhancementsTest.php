<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\SimpleAccountBook;
use App\Models\SimpleAccountEntry;
use App\Models\User;
use App\Services\Finance\SimpleAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SimpleAccountEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Africa/Cairo')->setDate(2026, 12, 7)->setTime(12, 0));
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
        app(SimpleAccountService::class)->open(['opening_cash' => '1000', 'opening_courier' => '5000', 'started_on' => '2026-12-01']);
    }

    private function summary(): array
    {
        return app(SimpleAccountService::class)->summary(SimpleAccountBook::findOrFail(1));
    }

    private function adjustment(string $target, int $expected): array
    {
        return ['target_balance' => $target, 'expected_courier' => $expected, 'idempotency_key' => (string) Str::uuid()];
    }

    private function record(string $type, string $amount, array $extra = []): void
    {
        $this->post(route('admin.simple-accounts.store'), array_replace(['type' => $type, 'amount' => $amount, 'occurred_on' => '2026-12-07', 'idempotency_key' => (string) Str::uuid()], $extra))->assertSessionHasNoErrors();
    }

    public function test_adjustment_sets_absolute_balance_once_and_never_changes_cash_or_expenses(): void
    {
        $data = $this->adjustment('٤٩٠٠', 500000) + ['adjustment_notes' => 'خصم مراجعة'];
        $this->post(route('admin.simple-accounts.adjust-courier'), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.simple-accounts.adjust-courier'), $data)->assertSessionHasNoErrors();
        $entry = SimpleAccountEntry::firstOrFail();
        $this->assertSame(-10000, $entry->amount_cents);
        $this->assertSame(500000, $entry->balance_before_cents);
        $this->assertSame(490000, $entry->balance_after_cents);
        $this->assertSame(100000, $this->summary()['cash']);
        $this->assertSame(490000, $this->summary()['courier']);
        $this->assertSame(0, $this->summary()['expenses']);
        $this->assertDatabaseCount('simple_account_entries', 1);
        $this->record('courier_collection', '3000');
        $this->assertSame(190000, $this->summary()['courier']);
        $this->assertSame(400000, $this->summary()['cash']);
        $this->get(route('admin.simple-accounts.index'))->assertOk()->assertSee('خصم مراجعة')->assertSee('تسوية مستحق الشحن');
    }

    public function test_zero_target_and_adjustment_reversal_preserve_collection_history(): void
    {
        $this->post(route('admin.simple-accounts.adjust-courier'), $this->adjustment('6000', 500000))->assertSessionHasNoErrors();
        $positive = SimpleAccountEntry::firstOrFail();
        $this->record('courier_collection', '5500');
        $this->post(route('admin.simple-accounts.void', $positive))->assertSessionHasErrors('amount');
        $this->assertNull($positive->fresh()->voided_at);
        $this->post(route('admin.simple-accounts.adjust-courier'), $this->adjustment('0', 50000))->assertSessionHasNoErrors();
        $this->assertSame(0, $this->summary()['courier']);
        $this->assertSame(650000, $this->summary()['cash']);
        $last = SimpleAccountEntry::latest('id')->firstOrFail();
        $this->post(route('admin.simple-accounts.void', $last))->assertSessionHasNoErrors();
        $this->assertSame(50000, $this->summary()['courier']);
    }

    public function test_stale_adjustments_and_generic_adjustment_injection_are_rejected(): void
    {
        $this->record('courier_collection', '100');
        $this->post(route('admin.simple-accounts.adjust-courier'), $this->adjustment('4800', 500000))->assertSessionHasErrors('target_balance');
        $this->post(route('admin.simple-accounts.store'), ['type' => 'courier_adjustment', 'amount' => '10', 'occurred_on' => '2026-12-07', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors('type');
        $this->assertDatabaseCount('simple_account_entries', 1);
        $this->assertSame(490000, $this->summary()['courier']);
    }

    public function test_month_filters_change_expenses_and_history_without_changing_current_balances(): void
    {
        $this->record('expense', '100', ['category' => 'advertising', 'occurred_on' => '2026-12-01', 'notes' => 'مصروف ديسمبر']);
        $this->travelTo(now('Africa/Cairo')->setDate(2027, 1, 31));
        $this->record('expense', '25.50', ['category' => 'execution', 'occurred_on' => '2027-01-31', 'notes' => 'مصروف آخر يوم يناير']);
        $this->get(route('admin.simple-accounts.index', ['month' => '2026-12']))->assertOk()->assertSee('مصروف ديسمبر')->assertDontSee('مصروف آخر يوم يناير')->assertViewHas('period', fn ($summary) => $summary['expenses'] === 10000)->assertViewHas('summary', fn ($summary) => $summary['cash'] === 87450);
        $this->get(route('admin.simple-accounts.index', ['month' => '2027-01']))->assertOk()->assertSee('مصروف آخر يوم يناير')->assertDontSee('مصروف ديسمبر')->assertViewHas('period', fn ($summary) => $summary['expenses'] === 2550);
        $this->get(route('admin.simple-accounts.index', ['month' => 'all']))->assertOk()->assertSee('مصروف ديسمبر')->assertSee('مصروف آخر يوم يناير')->assertViewHas('period', fn ($summary) => $summary['expenses'] === 12550);
        $this->get(route('admin.simple-accounts.index', ['month' => '2027-02']))->assertOk()->assertViewHas('period', fn ($summary) => $summary['expenses'] === 0);
    }
}
