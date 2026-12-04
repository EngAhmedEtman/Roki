<?php

namespace App\Support;

class Money
{
    public static function number(int $cents, bool $group = false): string
    {
        $absolute = abs($cents);
        $whole = intdiv($absolute, 100);
        $fraction = rtrim(str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT), '0');

        return ($cents < 0 ? '-' : '').($group ? number_format($whole) : (string) $whole).($fraction !== '' ? '.'.$fraction : '');
    }

    public static function trim(mixed $value): string
    {
        if ($value !== null && ! is_scalar($value)) {
            return '';
        }
        $value = (string) $value;

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
