<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_UNPAID = 'unpaid';

    public const STATUS_PARTIALLY_PAID = 'partially_paid';

    public const STATUS_PAID = 'paid';

    public const STATUS_OVERDUE = 'overdue';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REFUNDED = 'refunded';

    protected $fillable = [
        'client_id', 'order_id', 'number', 'status', 'issue_date', 'due_date', 'paid_date', 'subtotal',
        'discount', 'tax_rate', 'tax_total', 'total', 'amount_paid', 'currency', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'due_date' => 'date',
            'paid_date' => 'date',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax_rate' => 'decimal:4',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function balance(): float
    {
        return max(0, round((float) $this->total - (float) $this->amount_paid, 2));
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isOverdue(): bool
    {
        return ! $this->isPaid() && $this->due_date && $this->due_date->isPast()
            && ! in_array($this->status, [self::STATUS_DRAFT, self::STATUS_CANCELLED, self::STATUS_REFUNDED], true);
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'paid' => 'green',
            'unpaid' => 'amber',
            'partially_paid' => 'blue',
            'overdue' => 'red',
            'cancelled', 'refunded' => 'zinc',
            default => 'zinc',
        };
    }

    public function statusLabel(): string
    {
        return str($this->status)->replace('_', ' ')->title()->toString();
    }

    public function recalculate(): void
    {
        $subtotal = (float) $this->items()->sum('total');
        $discount = (float) $this->discount;
        $taxable = max(0, $subtotal - $discount);
        $tax = round($taxable * ((float) $this->tax_rate / 100), 2);
        $this->forceFill([
            'subtotal' => $subtotal,
            'tax_total' => $tax,
            'total' => round($taxable + $tax, 2),
        ])->save();

        $this->refreshStatus();
    }

    public function refreshStatus(): void
    {
        $paid = (float) $this->payments()->where('status', 'approved')->sum('amount');
        $total = (float) $this->total;

        if ($paid >= $total && $total > 0) {
            $this->forceFill([
                'amount_paid' => $paid,
                'status' => self::STATUS_PAID,
                'paid_date' => $this->paid_date ?? now()->toDateString(),
            ])->save();
        } elseif ($paid > 0) {
            $this->forceFill([
                'amount_paid' => $paid,
                'status' => $this->due_date?->isPast() ? self::STATUS_OVERDUE : self::STATUS_PARTIALLY_PAID,
            ])->save();
        } else {
            $this->forceFill([
                'amount_paid' => 0,
                'status' => $this->due_date?->isPast() ? self::STATUS_OVERDUE : self::STATUS_UNPAID,
            ])->save();
        }
    }
}
