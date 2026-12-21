<?php

use App\Models\Invoice;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('My invoices')] class extends Component
{
    public string $status = 'all';

    public function with(): array
    {
        $client = auth()->user()->client;
        $currency = strtoupper((string) ($client->currency ?: wedo_default_currency()));
        $query = $client->invoices()->latest('issue_date');

        if ($this->status !== 'all') {
            if ($this->status === 'unpaid') {
                $query->whereIn('status', ['unpaid', 'partially_paid', 'overdue']);
            } else {
                $query->where('status', $this->status);
            }
        }

        return [
            'invoices' => $query->get(),
            'counts' => [
                'all' => $client->invoices()->count(),
                'unpaid' => $client->invoices()->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])->count(),
                'paid' => $client->invoices()->where('status', 'paid')->count(),
            ],
            'currency' => $currency,
            'balance' => (float) $client->invoices()->where('currency', $currency)->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])->sum('total')
                - (float) $client->invoices()->where('currency', $currency)->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])->sum('amount_paid'),
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Invoices" subtitle="View, download and pay your hosting invoices." eyebrow="Billing">
        <x-slot:actions>
            <span class="rounded-xl border border-ink-200 bg-white px-4 py-2 text-sm">
                Balance due <span class="ml-1 font-bold text-ink-900">{{ wedo_money($balance, $currency) }}</span>
            </span>
        </x-slot:actions>
    </x-page-header>

    <div class="flex flex-wrap gap-2">
        @foreach (['all' => 'All', 'unpaid' => 'Unpaid', 'paid' => 'Paid'] as $key => $label)
            <button wire:click="$set('status', '{{ $key }}')"
                    class="wedo-btn wedo-btn-sm {{ $status === $key ? 'bg-ink-900 text-white' : 'border border-ink-200 bg-white text-ink-600 hover:bg-ink-50' }}">
                {{ $label }} ({{ $counts[$key] }})
            </button>
        @endforeach
    </div>

    @if ($invoices->isEmpty())
        <x-empty-state icon="invoice" title="No invoices found" description="Invoices for your orders and renewals will appear here." />
    @else
        <x-panel>
            <div class="overflow-x-auto">
                <table class="wedo-table">
                    <thead><tr><th>Invoice</th><th>Issued</th><th>Due</th><th>Status</th><th class="text-right">Total</th><th class="text-right">Balance</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($invoices as $invoice)
                            <tr>
                                <td class="font-semibold text-ink-900">{{ $invoice->number }}</td>
                                <td>{{ $invoice->issue_date?->format('M j, Y') }}</td>
                                <td>{{ $invoice->due_date?->format('M j, Y') }}</td>
                                <td><x-badge :color="$invoice->statusColor()">{{ $invoice->statusLabel() }}</x-badge></td>
                                <td class="text-right font-semibold"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td>
                                <td class="text-right"><x-money :amount="$invoice->balance()" :currency="$invoice->currency" /></td>
                                <td class="text-right">
                                    <a href="{{ route('portal.invoices.show', $invoice->id) }}" class="wedo-btn-secondary wedo-btn-sm">{{ $invoice->isPaid() ? 'View' : 'Pay' }}</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-panel>
    @endif
</div>
