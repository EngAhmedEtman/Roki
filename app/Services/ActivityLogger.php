<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;

class ActivityLogger
{
    public static function log(string $action, ?Model $subject = null, array $changes = []): void
    {
        ActivityLog::create(['user_id' => auth()->id(), 'action' => $action, 'subject_type' => $subject ? $subject::class : null, 'subject_id' => $subject?->getKey(), 'changes' => $changes, 'ip' => request()->ip(), 'user_agent' => mb_substr((string) request()->userAgent(), 0, 1000), 'created_at' => now()]);
    }
}
