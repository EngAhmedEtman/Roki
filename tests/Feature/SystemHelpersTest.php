<?php

namespace Tests\Feature;

use App\Support\CairoDate;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SystemHelpersTest extends TestCase
{
    public function test_money_is_exact_and_accepts_both_digit_sets(): void
    {
        foreach (['١٢٣٫٤٥' => 12345, '۱۲۳.۴۵' => 12345, '0.01' => 1, '999999999999.99' => 99999999999999] as $input => $expected) {
            $this->assertSame($expected, Money::parse($input));
        }
        $this->assertSame(3, Money::divide(5, 2));
        $this->assertSame(-3, Money::divide(-5, 2));
        $this->expectException(ValidationException::class);
        Money::parse('1.234');
    }

    public function test_cairo_calendar_boundaries_and_leap_month(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 23:30:00', 'UTC'));
        try {
            $this->assertSame('2026-12-04', CairoDate::today());
            $this->assertSame(['2028-02-01', '2028-02-29'], CairoDate::monthRange('2028-02'));
            $this->assertSame('2026-12', CairoDate::monthOf('2026-12-04'));
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
