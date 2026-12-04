<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_only_redundant_fractional_zeros_are_removed(): void
    {
        foreach ([0 => '0', 4500 => '45', 4550 => '45.5', 4525 => '45.25', 4501 => '45.01', 5 => '0.05', 50000 => '500', -4550 => '-45.5'] as $cents => $expected) {
            $this->assertSame($expected, Money::number($cents));
        }
        $this->assertSame('12,345.5', Money::number(1234550, true));
        $this->assertSame('500', Money::trim('500.00'));
        $this->assertSame('500', Money::trim('500'));
        $this->assertSame('45.25', Money::trim('45.2500'));
        $this->assertSame('', Money::trim(null));
        $this->assertSame('', Money::trim([]));
    }
}
