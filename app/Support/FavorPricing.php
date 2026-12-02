<?php

namespace App\Support;

class FavorPricing
{
    public const COMPONENTS = [
        'card' => 'الكارت الفارغ',
        'ribbon' => 'الفيونكة',
        'chocolate' => 'الشوكولاتة',
        'sticker' => 'الاستيكر على الشوكولاتة',
    ];

    public static function fromSettings(array $settings): array
    {
        $prices = [];
        foreach (self::COMPONENTS as $component => $label) {
            $value = $settings['pricing_'.$component] ?? null;
            $prices[$component] = is_numeric($value) && (float) $value >= 0
                ? (int) round((float) $value * 100)
                : null;
        }

        return ['prices' => $prices, 'currency' => 'ج.م.'];
    }
}
