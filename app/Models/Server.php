<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Server extends Model
{
    protected $fillable = [
        'name', 'hostname', 'port', 'username', 'api_token', 'use_ssl', 'verify_ssl', 'active',
        'max_accounts', 'status', 'last_checked_at', 'nameserver1', 'nameserver2',
        'nameserver3', 'nameserver4', 'notes',
    ];

    protected $hidden = ['api_token'];

    protected function casts(): array
    {
        return [
            'api_token' => 'encrypted',
            'use_ssl' => 'boolean',
            'verify_ssl' => 'boolean',
            'active' => 'boolean',
            'last_checked_at' => 'datetime',
        ];
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function usedAccounts(): int
    {
        return $this->services()->whereIn('status', ['active', 'suspended'])->count();
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'online' => 'green',
            'offline' => 'red',
            default => 'zinc',
        };
    }
}
