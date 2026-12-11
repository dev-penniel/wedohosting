<?php

namespace App\Models;

class BillingCycle
{
    public const CYCLES = [
        'monthly' => ['label' => 'Monthly', 'months' => 1],
        'quarterly' => ['label' => 'Quarterly', 'months' => 3],
        'semi_annually' => ['label' => 'Semi-Annually', 'months' => 6],
        'annually' => ['label' => 'Annually', 'months' => 12],
        'biennially' => ['label' => 'Biennially', 'months' => 24],
        'triennially' => ['label' => 'Triennially', 'months' => 36],
    ];

    public static function label(?string $cycle): string
    {
        return self::CYCLES[$cycle]['label'] ?? ucfirst((string) $cycle);
    }

    public static function months(?string $cycle): int
    {
        return self::CYCLES[$cycle]['months'] ?? 1;
    }

    public static function options(): array
    {
        return array_map(fn ($cycle) => $cycle['label'], self::CYCLES);
    }

    public static function advance(\Carbon\CarbonInterface $date, string $cycle): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse($date)->addMonths(self::months($cycle));
    }
}
