<?php

use App\Models\Setting;

if (! function_exists('wedo_money')) {
    /**
     * Format an amount using the platform currency symbol.
     */
    function wedo_money(float|int|string|null $amount, ?string $currency = null): string
    {
        $currency = $currency ?: (string) Setting::get('default_currency', 'NGN');

        $symbols = [
            'NGN' => '₦',
            'USD' => '$',
            'GBP' => '£',
            'EUR' => '€',
            'CAD' => 'C$',
            'ZAR' => 'R',
        ];

        $symbol = $symbols[$currency] ?? $currency.' ';

        return $symbol.number_format((float) $amount, 2);
    }
}
