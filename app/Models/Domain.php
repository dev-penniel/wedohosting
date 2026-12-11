<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Domain extends Model
{
    protected $fillable = [
        'client_id', 'registrar_id', 'domain', 'tld', 'status', 'registration_date',
        'expiry_date', 'auto_renew', 'privacy', 'locked', 'amount', 'transfer_secret', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'registration_date' => 'date',
            'expiry_date' => 'date',
            'auto_renew' => 'boolean',
            'privacy' => 'boolean',
            'locked' => 'boolean',
            'amount' => 'decimal:2',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(Registrar::class);
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'active' => 'green',
            'pending' => 'blue',
            'expired' => 'red',
            'transferred' => 'amber',
            default => 'zinc',
        };
    }
}
