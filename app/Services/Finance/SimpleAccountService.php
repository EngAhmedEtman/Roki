<?php

namespace App\Services\Finance;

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
    private function lockBook(): SimpleAccountBook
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
            ];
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
            ActivityLogger::log('simple_accounts.recorded', $entry, $attributes);

            return $entry;
        }, 5);
    }

    public function void(SimpleAccountEntry $entry): void
    {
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
            'cash' => $book->opening_cash_cents + $income + $collected - $expenses,
            'courier' => $book->opening_courier_cents + (int) ($totals['courier_due'] ?? 0) - $collected + (int) ($totals['courier_adjustment'] ?? 0),
            'income' => $income,
            'expenses' => $expenses,
            'collected' => $collected,
            'categories' => $book->entries()->active()->where('type', 'expense')->selectRaw('category, SUM(amount_cents) as total')->groupBy('category')->pluck('total', 'category'),
        ];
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
