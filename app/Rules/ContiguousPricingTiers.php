<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ContiguousPricingTiers implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }
        $tiers = [];
        foreach ($value as $tier) {
            if (! is_array($tier) || ! isset($tier['min'], $tier['max']) || ! is_numeric($tier['min']) || ! is_numeric($tier['max'])) {
                return;
            }
            $tiers[] = $tier;
        }
        usort($tiers, fn ($a, $b) => (int) $a['min'] <=> (int) $b['min']);
        foreach ($tiers as $index => $tier) {
            if ((int) $tier['max'] < (int) $tier['min']) {
                $fail('نهاية كل شريحة لازم تكون أكبر من أو تساوي بدايتها.');

                return;
            }
            if ($index === 0) {
                continue;
            }
            $previous = $tiers[$index - 1];
            if ((int) $tier['min'] <= (int) $previous['min'] || (int) $tier['min'] < (int) $previous['max']) {
                $fail('شرائح الكميات متداخلة. ممكن نهاية شريحة تساوي بداية اللي بعدها فقط.');

                return;
            }
            if ((int) $tier['min'] > (int) $previous['max'] + 1) {
                $fail('خلّي شرائح الكميات متصلة من غير أعداد ناقصة بينها.');

                return;
            }
        }
    }
}
