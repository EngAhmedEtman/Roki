<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class Money
{
    public static function normalize(string $value): string
    {
        return strtr(trim($value), array_combine(preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹٫', -1, PREG_SPLIT_NO_EMPTY), str_split('01234567890123456789.')));
    }

    public static function parse(string $value): int
    {
        $value = self::normalize($value);
        if (! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $value)) {
            throw ValidationException::withMessages(['amount' => 'اكتب مبلغًا موجبًا بحد أقصى منزلتين عشريتين.']);
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function divide(int $numerator, int $denominator): int
    {
        if ($denominator <= 0) {
            throw new \InvalidArgumentException('المقام يجب أن يكون موجبًا.');
        }

        return ($numerator < 0 ? -1 : 1) * (intdiv(abs($numerator), $denominator) + ((abs($numerator) % $denominator) * 2 >= $denominator ? 1 : 0));
    }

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
