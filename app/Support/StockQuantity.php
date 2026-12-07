<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class StockQuantity
{
    public const MAX = 999999999999;

    public static function parse(string $value): int
    {
        $value = Money::normalize($value);
        if (! preg_match('/^\d{1,9}(?:\.\d{1,3})?$/D', $value)) {
            throw ValidationException::withMessages(['quantity' => 'اكتب كمية موجبة بحد أقصى 9 أرقام و3 منازل عشرية.']);
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $whole * 1000 + (int) str_pad($fraction, 3, '0');
    }

    public static function number(int $milli): string
    {
        $fraction = rtrim(str_pad((string) (abs($milli) % 1000), 3, '0', STR_PAD_LEFT), '0');

        return ($milli < 0 ? '-' : '').number_format(intdiv(abs($milli), 1000)).($fraction !== '' ? '.'.$fraction : '');
    }
}
