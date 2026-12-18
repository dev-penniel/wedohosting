<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Registrar extends Model
{
    protected $fillable = [
        'name', 'driver', 'username', 'api_key', 'api_secret', 'sandbox', 'active',
        'default_margin', 'nameservers', 'notes',
    ];

    protected $hidden = ['api_key', 'api_secret'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'api_secret' => 'encrypted',
            'nameservers' => 'array',
            'sandbox' => 'boolean',
            'active' => 'boolean',
            'default_margin' => 'decimal:2',
        ];
    }

    public function driverLabel(): string
    {
        return match ($this->driver) {
            'namecheap' => 'Namecheap',
            'domainnameapi' => 'DomainNameAPI',
            default => 'Sandbox',
        };
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function tldPrices(): HasMany
    {
        return $this->hasMany(TldPrice::class);
    }
}
