<?php

namespace App\Services\Finance;

use App\Models\IndependentCustodyEntry;
use App\Models\IndependentCustodyHolder;
use App\Services\ActivityLogger;
use App\Support\CairoDate;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IndependentCustodyService
{
    public function createHolder(array $data): IndependentCustodyHolder
    {
        try {
            return DB::transaction(function () use ($data) {
                $opening = Money::parse($data['opening_amount']);
                $book = app(SimpleAccountService::class)->lockBook();
                $holder = IndependentCustodyHolder::firstOrCreate(['creation_key' => $data['idempotency_key']], ['name' => $data['name'], 'opened_on' => $data['opened_on']]);
                if (! $holder->wasRecentlyCreated) {
                    $original = (int) ($holder->entries()->where('type', 'opening')->value('amount_cents') ?? 0);
                    if ($holder->name !== $data['name'] || $holder->opened_on->toDateString() !== $data['opened_on'] || $original !== $opening) {
                        throw ValidationException::withMessages(['name' => 'طلب الإضافة محفوظ ببيانات مختلفة. حدّث الصفحة.']);
                    }

                    return $holder;
                }
                if ($opening > 0) {
                    $entry = $holder->entries()->create(['idempotency_key' => $data['idempotency_key'], 'type' => 'opening', 'amount_cents' => $opening, 'occurred_on' => $data['opened_on'], 'created_by' => auth()->id()]);
                    app(SimpleAccountService::class)->recordCustody($entry, $book);
                }
                ActivityLogger::log('independent_custody.holder_created', $holder);

                return $holder;
            }, 5);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['name' => 'الاسم مسجل بالفعل في العهد المستقلة.']);
        }
    }

    private function lockHolder(int $id): IndependentCustodyHolder
    {
        IndependentCustodyHolder::whereKey($id)->increment('revision');

        return IndependentCustodyHolder::findOrFail($id);
    }

    public function record(array $data): IndependentCustodyEntry
    {
        try {
            return DB::transaction(function () use ($data) {
                $book = app(SimpleAccountService::class)->lockBook();
                $holder = $this->lockHolder((int) $data['holder_id']);
                $amount = Money::parse($data['amount']);
                if ($amount <= 0 || ! in_array($data['type'], ['grant', 'expense', 'return'], true)) {
                    throw ValidationException::withMessages(['amount' => 'اختار نوع حركة صحيح ومبلغًا أكبر من صفر.']);
                }
                if ($data['occurred_on'] < $holder->opened_on->toDateString()) {
                    throw ValidationException::withMessages(['occurred_on' => 'الحركة يجب أن تكون من تاريخ بداية العهدة أو بعده.']);
                }
                $attributes = ['independent_custody_holder_id' => $holder->id, 'type' => $data['type'], 'amount_cents' => $amount, 'occurred_on' => $data['occurred_on'], 'category' => $data['type'] === 'expense' ? $data['category'] : null, 'notes' => $data['notes'] ?? null];
                $existing = IndependentCustodyEntry::where('idempotency_key', $data['idempotency_key'])->first();
                if ($existing) {
                    foreach ($attributes as $key => $value) {
                        $stored = $key === 'occurred_on' ? $existing->occurred_on->toDateString() : $existing->$key;
                        if ($stored !== $value) {
                            throw ValidationException::withMessages(['amount' => 'الطلب محفوظ ببيانات مختلفة. حدّث الصفحة قبل تسجيل حركة جديدة.']);
                        }
                    }

                    return $existing;
                }
                $entry = $holder->entries()->create($attributes + ['idempotency_key' => $data['idempotency_key'], 'created_by' => auth()->id()]);
                $this->assertHistory($holder);
                app(SimpleAccountService::class)->recordCustody($entry, $book);
                ActivityLogger::log('independent_custody.recorded', $entry);

                return $entry;
            }, 5);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['amount' => 'طلب الحفظ مستخدم بالفعل. حدّث الصفحة.']);
        }
    }

    public function void(IndependentCustodyEntry $entry): void
    {
        DB::transaction(function () use ($entry) {
            $book = app(SimpleAccountService::class)->lockBook();
            $holder = $this->lockHolder($entry->independent_custody_holder_id);
            $entry = $holder->entries()->findOrFail($entry->id);
            if ($entry->voided_at) {
                return;
            }
            $entry->update(['voided_at' => now(), 'voided_by' => auth()->id()]);
            $this->assertHistory($holder);
            $accountEntry = $entry->accountEntry()->firstOrFail();
            $accountEntry->update(['voided_at' => $entry->voided_at, 'voided_by' => $entry->voided_by]);
            if ($entry->type === 'return' && ! $accountEntry->is_legacy_custody) {
                app(SimpleAccountService::class)->assertCashAvailable($book, $accountEntry);
            }
            ActivityLogger::log('independent_custody.voided', $entry);
        }, 5);
    }

    private function assertHistory(IndependentCustodyHolder $holder): void
    {
        $balance = 0;
        foreach ($holder->entries()->active()->orderBy('occurred_on')->orderBy('id')->get() as $entry) {
            $balance += $entry->effect();
            if ($balance < 0) {
                throw ValidationException::withMessages(['amount' => 'المصروف أو المبلغ المرتجع أكبر من المتاح مع الشخص في تاريخ الحركة. راجع المبلغ والتاريخ.']);
            }
        }
    }

    public function summary(?int $holder, string $month): array
    {
        $query = IndependentCustodyEntry::active()->when($holder, fn ($q) => $q->where('independent_custody_holder_id', $holder));
        $balance = (int) (clone $query)->selectRaw("COALESCE(SUM(CASE WHEN type IN ('opening','grant') THEN amount_cents ELSE -amount_cents END), 0) AS balance")->value('balance');
        $totals = (clone $query)->when($month !== 'all', fn ($q) => $q->whereDateBetween('occurred_on', CairoDate::monthRange($month)))->selectRaw('type, SUM(amount_cents) AS total')->groupBy('type')->pluck('total', 'type');

        return ['balance' => $balance, 'granted' => (int) ($totals['grant'] ?? 0) + (int) ($totals['opening'] ?? 0), 'expenses' => (int) ($totals['expense'] ?? 0), 'returned' => (int) ($totals['return'] ?? 0)];
    }
}
