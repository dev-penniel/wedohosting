<?php

use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Payments')] class extends Component
{
    public function with(): array
    {
        $client = auth()->user()->client;
        $currency = strtoupper((string) ($client->currency ?: wedo_default_currency()));

        return [
            'payments' => $client->payments()->with('invoice')->latest()->get(),
            'currency' => $currency,
            'totalPaid' => (float) $client->payments()->where('currency', $currency)->where('status', 'approved')->sum('amount'),
            'pending' => $client->payments()->where('status', 'pending')->count(),
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Payments" subtitle="Every payment made on your WEDO account." eyebrow="Billing">
        <x-slot:actions>
            <span class="rounded-xl border border-ink-200 bg-white px-4 py-2 text-sm">Paid to date <span class="ml-1 font-bold text-ink-900"><x-money :amount="$totalPaid" :currency="$currency" /></span></span>
        </x-slot:actions>
    </x-page-header>

    @if ($pending > 0)
        <x-alert type="warning" title="Payments awaiting verification">
            You have {{ $pending }} payment(s) pending verification. We'll email you once they're approved.
        </x-alert>
    @endif

    @if ($payments->isEmpty())
        <x-empty-state icon="credit-card" title="No payments yet" description="Payments you make by card, wallet or bank transfer will appear here." />
    @else
        <x-panel>
            <div class="overflow-x-auto">
                <table class="wedo-table">
                    <thead><tr><th>Reference</th><th>Invoice</th><th>Method</th><th>Date</th><th>Status</th><th class="text-right">Amount</th></tr></thead>
                    <tbody>
                        @foreach ($payments as $payment)
                            <tr>
                                <td class="font-mono text-xs font-semibold text-ink-900">{{ $payment->reference }}</td>
                                <td>
                                    @if ($payment->invoice)
                                        <a href="{{ route('portal.invoices.show', $payment->invoice->id) }}" class="wedo-link">{{ $payment->invoice->number }}</a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>{{ ucfirst(str_replace('_', ' ', $payment->method)) }}</td>
                                <td>{{ $payment->created_at->format('M j, Y') }}</td>
                                <td><x-badge :color="$payment->statusColor()">{{ ucfirst($payment->status) }}</x-badge></td>
                                <td class="text-right font-semibold"><x-money :amount="$payment->amount" :currency="$payment->currency" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-panel>
    @endif
</div>
