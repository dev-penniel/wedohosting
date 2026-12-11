<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    protected $fillable = ['client_id', 'number', 'subject', 'department', 'priority', 'status', 'last_reply_at'];

    protected function casts(): array
    {
        return ['last_reply_at' => 'datetime'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(TicketReply::class);
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'open' => 'blue', 'answered' => 'green', 'pending' => 'amber', 'closed' => 'zinc', default => 'zinc',
        };
    }
}
