<?php

namespace App\Services\Finance;

use App\Models\IndependentCustodyEntry;
use App\Models\SimpleAccountBook;
use App\Models\SimpleAccountEntry;
use App\Services\ActivityLogger;
use App\Support\CairoDate;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SimpleAccountService
{
    /** All writes acquire the same database lock, including on SQLite. */
    public function lockBook(): SimpleAccountBook
    {
        SimpleAccountBook::whereKey(1)->increment('revision');

        return SimpleAccountBook::findOrFail(1);
    }

    public function open(array $data): void
    {
        DB::transaction(function () use ($data) {
            $book = $this->lockBook();
            $cash = Money::parse($data['opening_cash']);
            $courier = Money::parse($data['opening_courier']);
            if ($book->started_on) {
                if ($book->opening_cash_cents === $cash && $book->opening_courier_cents === $courier && $book->started_on->toDateString() === $data['started_on']) {
                    return;
                }
                throw ValidationException::withMessages(['opening_cash' => 'تم حفظ أرصدة البداية بالفعل. سجّل أي تغيير كحركة جديدة.']);
            }
            $book->update(['opening_cash_cents' => $cash, 'opening_courier_cents' => $courier, 'started_on' => $data['started_on']]);
            ActivityLogger::log('simple_accounts.opened', $book, ['cash_cents' => $cash, 'courier_cents' => $courier, 'started_on' => $data['started_on']]);
        }, 5);
    }

    public function record(array $data): SimpleAccountEntry
    {
        $source = $data['payment_source'] ?? 'cash';
        $transfer = in_array($data['type'], ['custody_grant', 'custody_return'], true);
        if ($transfer || ($data['type'] === 'expense' && $source !== 'cash')) {
            if (! $transfer && ! preg_match('/^custody:([1-9]\d*)$/D', $source, $match)) {
                throw ValidationException::withMessages(['payment_source' => 'اختار الخزنة أو صاحب عهدة صحيح.']);
            }
            $entry = app(IndependentCustodyService::class)->record([
                'holder_id' => $transfer ? $data['holder_id'] : $match[1],
                'type' => $transfer ? ($data['type'] === 'custody_grant' ? 'grant' : 'return') : 'expense',
                'amount' => $data['amount'], 'category' => $data['category'] ?? null, 'occurred_on' => $data['occurred_on'],
                'notes' => $data['notes'] ?? null, 'idempotency_key' => $data['idempotency_key'],
            ]);

            return $entry->accountEntry()->firstOrFail();
        }

        return DB::transaction(function () use ($data) {
            $book = $this->lockBook();
            if (! $book->started_on) {
                throw ValidationException::withMessages(['amount' => 'حدّد أرصدة البداية أولًا.']);
            }
            if ($data['occurred_on'] < $book->started_on->toDateString()) {
                throw ValidationException::withMessages(['occurred_on' => 'تاريخ الحركة يجب أن يكون من تاريخ البداية أو بعده.']);
            }
            $attributes = [
                'type' => $data['type'],
                'amount_cents' => Money::parse($data['amount']),
                'category' => $data['type'] === 'expense' ? $data['category'] : null,
                'occurred_on' => $data['occurred_on'],
                'notes' => $data['notes'] ?? null,
                'independent_custody_entry_id' => null,
            ];
            if (! in_array($data['type'], ['income', 'expense', 'courier_due', 'courier_collection'], true) || $attributes['amount_cents'] <= 0) {
                throw ValidationException::withMessages(['amount' => 'اختار نوع حركة صحيح ومبلغًا أكبر من صفر.']);
            }
            $existing = $book->entries()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                foreach ($attributes as $key => $value) {
                    $stored = $key === 'occurred_on' ? $existing->occurred_on->toDateString() : $existing->$key;
                    if ($stored !== $value) {
                        throw ValidationException::withMessages(['amount' => 'هذا الطلب محفوظ ببيانات مختلفة. حدّث الصفحة قبل تسجيل حركة جديدة.']);
                    }
                }

                return $existing;
            }
            $entry = $book->entries()->create($attributes + ['idempotency_key' => $data['idempotency_key'], 'created_by' => auth()->id()]);
            if ($entry->type === 'courier_collection') {
                $this->assertCourierBalance($book);
            }
            $this->assertCustodyFunding($book);
            ActivityLogger::log('simple_accounts.recorded', $entry, $attributes);

            return $entry;
        }, 5);
    }

    public function void(SimpleAccountEntry $entry): void
    {
        if ($entry->independent_custody_entry_id) {
            app(IndependentCustodyService::class)->void($entry->custodyEntry);

            return;
        }
        DB::transaction(function () use ($entry) {
            $book = $this->lockBook();
            $entry = $book->entries()->findOrFail($entry->id);
            if ($entry->voided_at) {
                return;
            }
            $entry->update(['voided_at' => now(), 'voided_by' => auth()->id()]);
            if (in_array($entry->type, ['courier_due', 'courier_adjustment'], true)) {
                $this->assertCourierBalance($book);
            }
            $this->assertCustodyFunding($book);
            ActivityLogger::log('simple_accounts.voided', $entry);
        }, 5);
    }

    private function assertCourierBalance(SimpleAccountBook $book): void
    {
        $balance = $book->opening_courier_cents;
        foreach ($book->entries()->active()->whereIn('type', ['courier_due', 'courier_collection', 'courier_adjustment'])->orderBy('occurred_on')->orderBy('id')->get() as $entry) {
            $balance += $entry->courierEffect();
            if ($balance < 0) {
                throw ValidationException::withMessages(['amount' => 'العملية تجعل تحصيل الشحن أكبر من المستحق في تاريخ التحصيل. راجع المبلغ والتاريخ والمستحقات المسجلة.']);
            }
        }
    }

    public function summary(SimpleAccountBook $book): array
    {
        $totals = $book->entries()->active()->selectRaw('type, SUM(amount_cents) as total')->groupBy('type')->pluck('total', 'type');
        $income = (int) ($totals['income'] ?? 0);
        $expenses = (int) ($totals['expense'] ?? 0);
        $collected = (int) ($totals['courier_collection'] ?? 0);

        return [
            'cash' => $book->opening_cash_cents + (int) $book->entries()->active()->selectRaw("COALESCE(SUM(CASE WHEN is_legacy_custody = 1 THEN 0 WHEN type IN ('income','courier_collection','custody_return') THEN amount_cents WHEN type = 'custody_grant' OR (type = 'expense' AND independent_custody_entry_id IS NULL) THEN -amount_cents ELSE 0 END), 0) AS cash_effect")->value('cash_effect'),
            'courier' => $book->opening_courier_cents + (int) ($totals['courier_due'] ?? 0) - $collected + (int) ($totals['courier_adjustment'] ?? 0),
            'income' => $income,
            'expenses' => $expenses,
            'collected' => $collected,
            'custody' => (int) IndependentCustodyEntry::active()->selectRaw("COALESCE(SUM(CASE WHEN type IN ('opening','grant') THEN amount_cents ELSE -amount_cents END), 0) AS balance")->value('balance'),
            'categories' => $book->entries()->active()->where('type', 'expense')->selectRaw('category, SUM(amount_cents) as total')->groupBy('category')->pluck('total', 'category'),
        ];
    }

    public function recordCustody(IndependentCustodyEntry $entry, SimpleAccountBook $book): SimpleAccountEntry
    {
        if (! $book->started_on || $entry->occurred_on->toDateString() < $book->started_on->toDateString()) {
            throw ValidationException::withMessages(['occurred_on' => 'ابدأ الحسابات المبسطة أولًا، واختار تاريخًا من بداية الخزنة أو بعدها.']);
        }
        $existing = $book->entries()->where('idempotency_key', $entry->idempotency_key)->first();
        if ($existing) {
            throw ValidationException::withMessages(['amount' => 'طلب الحفظ مستخدم في حركة أخرى. حدّث الصفحة قبل التسجيل.']);
        }
        $accountEntry = $book->entries()->create([
            'idempotency_key' => $entry->idempotency_key, 'independent_custody_entry_id' => $entry->id,
            'type' => match ($entry->type) {
                'opening', 'grant' => 'custody_grant', 'return' => 'custody_return', default => 'expense'
            },
            'amount_cents' => $entry->amount_cents, 'category' => $entry->category, 'occurred_on' => $entry->occurred_on->toDateString(),
            'notes' => $entry->notes, 'created_by' => $entry->created_by,
        ]);
        if ($accountEntry->type === 'custody_grant') {
            $this->assertCashAvailable($book, $accountEntry);
        }
        ActivityLogger::log('simple_accounts.custody_recorded', $accountEntry);

        return $accountEntry;
    }

    public function assertCashAvailable(SimpleAccountBook $book, SimpleAccountEntry $boundary): void
    {
        $cash = $book->opening_cash_cents;
        $from = $boundary->occurred_on->toDateString();
        foreach ($book->entries()->active()->orderBy('occurred_on')->orderBy('id')->get() as $entry) {
            $cash += $entry->cashEffect();
            $date = $entry->occurred_on->toDateString();
            if (($date > $from || ($date === $from && $entry->id >= $boundary->id)) && $cash < 0) {
                throw ValidationException::withMessages(['amount' => 'المبلغ أكبر من المتاح بالخزنة في تاريخ الحركة أو يجعل حركة لاحقة بلا رصيد. راجع المبلغ والتاريخ.']);
            }
        }
        if ($cash < 0) {
            throw ValidationException::withMessages(['amount' => 'المبلغ أكبر من الرصيد المتاح بالخزنة.']);
        }
    }

    private function assertCustodyFunding(SimpleAccountBook $book): void
    {
        if (! $book->entries()->active()->where('type', 'custody_grant')->where('is_legacy_custody', false)->exists()) {
            return;
        }
        $cash = $book->opening_cash_cents;
        foreach ($book->entries()->active()->orderBy('occurred_on')->orderBy('id')->get() as $entry) {
            $cash += $entry->cashEffect();
            if ($entry->type === 'custody_grant' && ! $entry->is_legacy_custody && $cash < 0) {
                throw ValidationException::withMessages(['amount' => 'الحركة تؤثر على فلوس تم تسليمها كعهدة. راجع الرصيد والتاريخ أو ألغِ التسليم أولًا.']);
            }
        }
    }

    public function adjustCourier(array $data): SimpleAccountEntry
    {
        return DB::transaction(function () use ($data) {
            $book = $this->lockBook();
            if (! $book->started_on) {
                throw ValidationException::withMessages(['target_balance' => 'حدّد أرصدة البداية أولًا.']);
            }
            $target = Money::parse($data['target_balance']);
            $existing = $book->entries()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                if ($existing->type !== 'courier_adjustment' || $existing->balance_after_cents !== $target || $existing->notes !== ($data['adjustment_notes'] ?? null)) {
                    throw ValidationException::withMessages(['target_balance' => 'طلب التسوية محفوظ ببيانات مختلفة. حدّث الصفحة.']);
                }

                return $existing;
            }
            $before = $this->summary($book)['courier'];
            if ($before !== (int) $data['expected_courier']) {
                throw ValidationException::withMessages(['target_balance' => 'رصيد شركة الشحن اتغير منذ فتح الصفحة. حدّث الصفحة وراجع الرصيد قبل التسوية.']);
            }
            if ($before === $target) {
                throw ValidationException::withMessages(['target_balance' => 'الرصيد الجديد يساوي الرصيد الحالي؛ لا توجد تسوية لتسجيلها.']);
            }
            $entry = $book->entries()->create([
                'idempotency_key' => $data['idempotency_key'], 'type' => 'courier_adjustment',
                'amount_cents' => $target - $before, 'balance_before_cents' => $before, 'balance_after_cents' => $target,
                'occurred_on' => CairoDate::today(), 'notes' => $data['adjustment_notes'] ?? null, 'created_by' => auth()->id(),
            ]);
            $this->assertCourierBalance($book);
            ActivityLogger::log('simple_accounts.courier_adjusted', $entry, ['before_cents' => $before, 'after_cents' => $target]);

            return $entry;
        }, 5);
    }

    public function periodSummary(SimpleAccountBook $book, string $month): array
    {
        $query = $book->entries()->active()->whereDateBetween('occurred_on', CairoDate::monthRange($month));
        $totals = (clone $query)->selectRaw('type, SUM(amount_cents) as total')->groupBy('type')->pluck('total', 'type');

        return [
            'income' => (int) ($totals['income'] ?? 0), 'expenses' => (int) ($totals['expense'] ?? 0),
            'collected' => (int) ($totals['courier_collection'] ?? 0),
            'categories' => (clone $query)->where('type', 'expense')->selectRaw('category, SUM(amount_cents) as total')->groupBy('category')->pluck('total', 'category'),
        ];
    }
}
