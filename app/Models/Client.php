<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Client extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'user_id', 'reference', 'first_name', 'last_name', 'company', 'email', 'phone',
        'address1', 'address2', 'city', 'state', 'postcode', 'country', 'tax_id',
        'currency', 'credit_balance', 'status', 'notes',
    ];

    protected function casts(): array
    {
        return ['credit_balance' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $client) {
            $client->reference ??= 'WEDO-'.strtoupper(Str::random(8));
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function displayName(): string
    {
        return $this->company ?: $this->fullName();
    }

    public function outstandingBalance(): float
    {
        $currency = strtoupper((string) ($this->currency ?: wedo_default_currency()));

        return (float) $this->invoices()
            ->where('currency', $currency)
            ->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])
            ->sum('total') - (float) $this->invoices()
            ->where('currency', $currency)
            ->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])
            ->sum('amount_paid');
    }

    public function activeServicesCount(): int
    {
        return $this->services()->where('status', 'active')->count();
    }
}
