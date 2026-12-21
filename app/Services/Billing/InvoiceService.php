<?php

namespace App\Services\Billing;

use App\Models\BillingCycle;
use App\Models\Client;
use App\Models\CreditTransaction;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Service;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    public function nextNumber(): string
    {
        $prefix = Setting::get('invoice_prefix', 'INV');
        $year = now()->year;

        $sequence = (int) Setting::get('invoice_next_number', 1);

        do {
            $number = sprintf('%s-%s-%05d', $prefix, $year, $sequence);
            $sequence++;
        } while (Invoice::query()->where('number', $number)->exists());

        Setting::set('invoice_next_number', $sequence, 'billing');

        return $number;
    }

    /**
     * @param  array<int, array{description: string, quantity?: float, unit_price: float, type?: string, related_type?: string, related_id?: int}>  $items
     */
    public function createForClient(Client $client, array $items, array $options = []): Invoice
    {
        return DB::transaction(function () use ($client, $items, $options) {
            $taxRate = (float) ($options['tax_rate'] ?? Setting::get('default_tax_rate', 0));
            $dueDays = (int) ($options['due_days'] ?? Setting::get('invoice_due_days', 7));

            $invoice = Invoice::create([
                'client_id' => $client->id,
                'number' => $this->nextNumber(),
                'status' => $options['status'] ?? Invoice::STATUS_UNPAID,
                'issue_date' => $options['issue_date'] ?? now()->toDateString(),
                'due_date' => $options['due_date'] ?? now()->addDays($dueDays)->toDateString(),
                'discount' => $options['discount'] ?? 0,
                'tax_rate' => $taxRate,
                'currency' => strtoupper((string) ($options['currency'] ?? $client->currency ?? wedo_default_currency())),
                'notes' => $options['notes'] ?? null,
            ]);

            foreach ($items as $item) {
                $quantity = $item['quantity'] ?? 1;
                $invoice->items()->create([
                    'type' => $item['type'] ?? 'service',
                    'description' => $item['description'],
                    'quantity' => $quantity,
                    'unit_price' => $item['unit_price'],
                    'total' => round($quantity * $item['unit_price'], 2),
                    'related_type' => $item['related_type'] ?? null,
                    'related_id' => $item['related_id'] ?? null,
                ]);
            }

            $invoice->recalculate();

            return $invoice->fresh(['items']);
        });
    }

    public function createForService(Service $service, ?string $description = null): Invoice
    {
        return $this->createForClient($service->client, [[
            'description' => $description ?? sprintf('%s — %s (%s)', $service->product?->name ?? 'Hosting', $service->domain, BillingCycle::label($service->billing_cycle)),
            'unit_price' => (float) $service->amount,
            'type' => 'service',
            'related_type' => Service::class,
            'related_id' => $service->id,
        ]]);
    }

    public function applyPayment(Invoice $invoice, Payment $payment): void
    {
        DB::transaction(function () use ($invoice, $payment) {
            $invoice->refresh();
            $invoice->refreshStatus();

            if ($invoice->isPaid()) {
                $this->settleRenewals($invoice);
            }
        });
    }

    public function settleRenewals(Invoice $invoice): void
    {
        foreach ($invoice->items()->where('related_type', Service::class)->get() as $item) {
            $service = Service::find($item->related_id);
            if (! $service) {
                continue;
            }

            $base = $service->next_due_date && $service->next_due_date->isFuture()
                ? $service->next_due_date
                : now();

            $service->update([
                'next_due_date' => BillingCycle::advance($base, $service->billing_cycle)->toDateString(),
                'status' => $service->status === Service::STATUS_PENDING ? Service::STATUS_ACTIVE : $service->status,
            ]);

            if ($service->status === Service::STATUS_SUSPENDED) {
                $service->update(['status' => Service::STATUS_ACTIVE, 'suspended_at' => null]);
            }
        }
    }

    public function addCredit(Client $client, float $amount, string $description, ?int $invoiceId = null): CreditTransaction
    {
        return DB::transaction(function () use ($client, $amount, $description, $invoiceId) {
            $transaction = CreditTransaction::create([
                'client_id' => $client->id,
                'invoice_id' => $invoiceId,
                'created_by' => auth()->id(),
                'type' => $amount >= 0 ? 'credit' : 'debit',
                'amount' => $amount,
                'description' => $description,
            ]);

            $client->increment('credit_balance', $amount);
            $client->refresh();

            return $transaction;
        });
    }

    public function markOverdue(): int
    {
        return Invoice::query()
            ->whereIn('status', [Invoice::STATUS_UNPAID, Invoice::STATUS_PARTIALLY_PAID])
            ->whereDate('due_date', '<', now()->toDateString())
            ->update(['status' => Invoice::STATUS_OVERDUE]);
    }

    /**
     * Generate renewal invoices for services due within the configured window.
     */
    public function generateRenewalInvoices(): int
    {
        $window = (int) Setting::get('renewal_invoice_days', 7);
        $services = Service::query()
            ->with(['client', 'product'])
            ->where('status', Service::STATUS_ACTIVE)
            ->whereNotNull('next_due_date')
            ->whereDate('next_due_date', '<=', now()->addDays($window)->toDateString())
            ->get();

        $count = 0;
        foreach ($services as $service) {
            $alreadyInvoiced = $service->client->invoices()
                ->whereIn('status', [Invoice::STATUS_UNPAID, Invoice::STATUS_PARTIALLY_PAID, Invoice::STATUS_OVERDUE])
                ->whereHas('items', fn ($query) => $query->where('related_type', Service::class)->where('related_id', $service->id))
                ->exists();

            if ($alreadyInvoiced) {
                continue;
            }

            $this->createForService($service)->load('client');
            $count++;
        }

        return $count;
    }
}
