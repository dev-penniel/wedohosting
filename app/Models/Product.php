<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Product extends Model
{
    protected $fillable = [
        'name', 'slug', 'description', 'type', 'server_id', 'whm_package', 'billing_cycle',
        'price', 'renewal_price', 'setup_fee', 'stock', 'active', 'featured', 'sort_order', 'features',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'renewal_price' => 'decimal:2',
            'setup_fee' => 'decimal:2',
            'active' => 'boolean',
            'featured' => 'boolean',
            'features' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $product) {
            $product->slug ??= Str::slug($product->name);
        });
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }

    public function addons(): HasMany
    {
        return $this->hasMany(ProductAddon::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function priceFor(string $cycle): float
    {
        $price = $this->prices()->where('cycle', $cycle)->where('active', true)->first();

        return (float) ($price->price ?? $this->price);
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'reseller' => 'Reseller Hosting',
            'vps' => 'VPS',
            'addon' => 'Add-on',
            default => 'Shared Hosting',
        };
    }
}
