<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Service extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_TERMINATED = 'terminated';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'client_id', 'product_id', 'server_id', 'order_id', 'domain', 'username', 'password',
        'status', 'billing_cycle', 'amount', 'setup_fee', 'registration_date', 'next_due_date',
        'suspended_at', 'terminated_at', 'whm_account', 'notes',
    ];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'amount' => 'decimal:2',
            'setup_fee' => 'decimal:2',
            'registration_date' => 'date',
            'next_due_date' => 'date',
            'suspended_at' => 'datetime',
            'terminated_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function statusLabel(): string
    {
        return ucfirst($this->status);
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'active' => 'green',
            'suspended' => 'amber',
            'pending' => 'blue',
            'terminated', 'cancelled' => 'red',
            default => 'zinc',
        };
    }

    public function cycleLabel(): string
    {
        return BillingCycle::label($this->billing_cycle);
    }
}
