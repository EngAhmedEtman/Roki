<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class CairoDate
{
    public static function today(): string
    {
        return CarbonImmutable::now('Africa/Cairo')->toDateString();
    }

    public static function monthOf(string $date): string
    {
        return CarbonImmutable::parse($date, 'Africa/Cairo')->format('Y-m');
    }

    public static function monthRange(string $month): array
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month)) {
            throw new \InvalidArgumentException('شهر غير صحيح.');
        }
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, 'Africa/Cairo');

        return [$start->toDateString(), $start->endOfMonth()->toDateString()];
    }
}
