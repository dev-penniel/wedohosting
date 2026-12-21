<?php

use App\Models\Setting;

if (! function_exists('wedo_currency_symbols')) {
    /**
     * Common currency symbols keyed by ISO 4217 code.
     *
     * @return array<string, string>
     */
    function wedo_currency_symbols(): array
    {
        return [
            'ZAR' => 'R',
            'NGN' => '₦',
            'USD' => '$',
            'GBP' => '£',
            'EUR' => '€',
            'CAD' => 'C$',
            'AUD' => 'A$',
            'KES' => 'KSh',
            'GHS' => 'GH₵',
        ];
    }
}

if (! function_exists('wedo_default_currency')) {
    /**
     * Resolve the platform default currency (ZAR unless overridden in settings/config).
     */
    function wedo_default_currency(): string
    {
        $configured = config('app.currency', 'ZAR');

        try {
            $stored = Setting::get('default_currency');
        } catch (\Throwable) {
            $stored = null;
        }

        $currency = $stored ?: $configured ?: 'ZAR';

        return strtoupper(trim((string) $currency));
    }
}

if (! function_exists('wedo_currency_symbol')) {
    /**
     * Resolve the display symbol for a currency code (defaults to the platform currency).
     */
    function wedo_currency_symbol(?string $currency = null): string
    {
        $currency = strtoupper(trim((string) ($currency ?: wedo_default_currency())));

        return wedo_currency_symbols()[$currency] ?? $currency.' ';
    }
}

if (! function_exists('wedo_money')) {
    /**
     * Format an amount using the platform currency symbol.
     */
    function wedo_money(float|int|string|null $amount, ?string $currency = null): string
    {
        $currency = strtoupper(trim((string) ($currency ?: wedo_default_currency())));

        return wedo_currency_symbol($currency).number_format((float) $amount, 2);
    }
}
