<?php

namespace App\Support;

class AramexTracking
{
    public const BATCH_SIZE = 10;

    public static function code(?string $value): ?string
    {
        $value = preg_replace('/\s+/u', '', Money::normalize($value ?? ''));

        return preg_match('/^[a-zA-Z0-9]{1,50}$/D', $value) ? $value : null;
    }

    public static function groups(iterable $values): array
    {
        $codes = [];
        foreach ($values as $value) {
            if (($code = self::code($value)) !== null) {
                $codes[] = $code;
            }
        }

        return array_chunk(array_values(array_unique($codes, SORT_STRING)), self::BATCH_SIZE);
    }

    public static function url(array $codes): string
    {
        $groups = self::groups($codes);
        if (count($groups) !== 1) {
            throw new \InvalidArgumentException('Expected one group of up to ten tracking numbers.');
        }

        return 'https://www.aramex.com/eg/ar/track/results?source=aramex&ShipmentNumber='.str_replace('%2C', ',', rawurlencode(implode(',', $groups[0])));
    }
}
