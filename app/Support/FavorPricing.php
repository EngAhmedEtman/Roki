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
            if ($component === 'card') {
                continue;
            }
            $value = $settings['pricing_'.$component] ?? null;
            $prices[$component] = is_numeric($value) && (float) $value >= 0
                ? (int) round((float) $value * 100)
                : null;
        }

        $tiers = self::storedTiers($settings);
        $cardTiers = array_map(fn ($tier) => ['min' => (int) $tier['min'], 'max' => (int) $tier['max'], 'unitCents' => (int) round((float) $tier['price'] * 100)], $tiers);
        $shipping = json_decode($settings['shipping_rates'] ?? '[]', true);
        $shipping = is_array($shipping) ? array_values(array_filter($shipping, fn ($rate) => is_array($rate) && isset($rate['price']) && is_numeric($rate['price']) && (float) $rate['price'] >= 0)) : [];
        $shipping = array_map(fn ($rate) => ['label' => $rate['label'] ?? '', 'cents' => (int) round((float) $rate['price'] * 100)], $shipping);

        return ['prices' => $prices, 'tiers' => $cardTiers, 'minimumQuantity' => $cardTiers[0]['min'] ?? 1, 'shippingRates' => $shipping, 'currency' => 'ج.م.'];
    }

    public static function storedTiers(array $settings): array
    {
        // Keep the previously configured card price working until tiers are saved.
        if (! array_key_exists('pricing_tiers', $settings) && is_numeric($settings['pricing_card'] ?? null) && (float) $settings['pricing_card'] >= 0) {
            return [['min' => 1, 'max' => 1, 'price' => $settings['pricing_card']]];
        }
        $tiers = json_decode($settings['pricing_tiers'] ?? '[]', true);
        if (! is_array($tiers)) {
            return [];
        }
        $tiers = array_values(array_filter($tiers, fn ($tier) => is_array($tier) && isset($tier['min'], $tier['max'], $tier['price']) && is_numeric($tier['min']) && is_numeric($tier['max']) && is_numeric($tier['price']) && $tier['min'] >= 1 && $tier['max'] >= $tier['min'] && $tier['price'] >= 0));
        usort($tiers, fn ($a, $b) => (int) $a['min'] <=> (int) $b['min']);

        return $tiers;
    }
}
