<?php

namespace App\Services\Finance;

use App\Models\PeriodLock;
use App\Services\ActivityLogger;
use App\Support\CairoDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PeriodLockService
{
    public function assertOpen(string $date): void
    {
        $this->assertMonthOpen(CairoDate::monthOf($date));
    }

    public function assertMonthOpen(string $month): void
    {
        CairoDate::monthRange($month);
        if (PeriodLock::where('month', $month)->exists()) {
            throw ValidationException::withMessages(['occurred_on' => "الشهر $month مقفول. اختر تاريخًا في شهر مفتوح."]);
        }
    }

    public function firstOpen(string $month): string
    {
        CairoDate::monthRange($month);
        while (PeriodLock::where('month', $month)->exists()) {
            $month = CarbonImmutable::parse($month.'-01')->addMonth()->format('Y-m');
        }

        return $month;
    }

    public function lock(string $month, string $reason): void
    {
        Gate::authorize('periods.lock');
        CairoDate::monthRange($month);
        if (! trim($reason)) {
            throw ValidationException::withMessages(['notes' => 'السبب مطلوب.']);
        } DB::transaction(function () use ($month, $reason) {
            $lock = PeriodLock::firstOrCreate(['month' => $month], ['locked_by' => auth()->id(), 'locked_at' => now(), 'notes' => $reason]);
            Cache::forget('profit:'.$month);
            ActivityLogger::log('period.locked', $lock);
        });
    }

    public function unlock(string $month, string $reason): void
    {
        Gate::authorize('periods.unlock');
        if (! trim($reason)) {
            throw ValidationException::withMessages(['notes' => 'السبب مطلوب.']);
        } DB::transaction(function () use ($month, $reason) {
            $lock = PeriodLock::where('month', $month)->firstOrFail();
            ActivityLogger::log('period.unlocked', $lock, ['reason' => $reason]);
            $lock->delete();
            Cache::forget('profit:'.$month);
        });
    }
}
