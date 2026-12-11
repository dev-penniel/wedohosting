<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TldPrice extends Model
{
    protected $fillable = [
        'registrar_id', 'tld', 'register_price', 'renew_price', 'transfer_price',
        'margin_percent', 'active',
    ];

    protected function casts(): array
    {
        return [
            'register_price' => 'decimal:2',
            'renew_price' => 'decimal:2',
            'transfer_price' => 'decimal:2',
            'margin_percent' => 'decimal:2',
            'active' => 'boolean',
        ];
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(Registrar::class);
    }

    public function retailPrice(string $type = 'register'): float
    {
        $base = (float) match ($type) {
            'renew' => $this->renew_price,
            'transfer' => $this->transfer_price,
            default => $this->register_price,
        };

        return round($base * (1 + ((float) $this->margin_percent / 100)), 2);
    }
}
