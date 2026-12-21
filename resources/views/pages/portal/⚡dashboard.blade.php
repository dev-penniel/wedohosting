<?php

use App\Models\Invoice;
use App\Models\Service;
use App\Models\Ticket;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Client dashboard')] class extends Component
{
    public function with(): array
    {
        $client = auth()->user()->client;
        $currency = strtoupper((string) ($client->currency ?: wedo_default_currency()));
        $unpaid = $client->invoices()->where('currency', $currency)->whereIn('status', ['unpaid', 'partially_paid', 'overdue']);

        return [
            'client' => $client,
            'currency' => $currency,
            'services' => $client->services()->with('product')->latest()->take(5)->get(),
            'invoices' => $client->invoices()->latest('issue_date')->take(5)->get(),
            'domains' => $client->domains()->orderBy('expiry_date')->take(5)->get(),
            'openTickets' => $client->tickets()->whereIn('status', ['open', 'pending', 'answered'])->count(),
            'stats' => [
                'active' => $client->services()->where('status', Service::STATUS_ACTIVE)->count(),
                'due' => (float) (clone $unpaid)->sum('total') - (float) (clone $unpaid)->sum('amount_paid'),
                'domains' => $client->domains()->count(),
                'invoices' => (clone $unpaid)->count(),
            ],
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header
        :title="'Welcome back, '.auth()->user()->name"
        subtitle="Here's a snapshot of your hosting, domains and billing."
        eyebrow="Client area">
        <x-slot:actions>
            <a href="{{ route('store.hosting') }}" class="wedo-btn-primary"><x-icon name="plus" class="size-4" /> Order hosting</a>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Active services" :value="$stats['active']" icon="box" hint="Hosting accounts" />
        <x-stat-card label="Amount due" :value="wedo_money($stats['due'], $currency)" icon="invoice" hint="Unpaid invoices" />
        <x-stat-card label="Domains" :value="$stats['domains']" icon="globe" hint="Registered with WEDO" />
        <x-stat-card label="Open tickets" :value="$openTickets" icon="lifebuoy" hint="Support requests" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-panel title="Your services" subtitle="Recently added hosting accounts">
                <x-slot:actions>
                    <a href="{{ route('portal.services.index') }}" class="wedo-btn-secondary wedo-btn-sm">View all</a>
                </x-slot:actions>

                @if ($services->isEmpty())
                    <div class="p-5">
                        <x-empty-state icon="box" title="No services yet" description="Order your first hosting plan to get started.">
                            <x-slot:action>
                                <a href="{{ route('store.hosting') }}" class="wedo-btn-primary wedo-btn-sm">Browse plans</a>
                            </x-slot:action>
                        </x-empty-state>
                    </div>
                @else
                    <div class="divide-y divide-ink-100">
                        @foreach ($services as $service)
                            <div class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <p class="truncate text-sm font-semibold text-ink-900">{{ $service->domain }}</p>
                                        <x-badge :color="$service->statusColor()">{{ $service->statusLabel() }}</x-badge>
                                    </div>
                                    <p class="mt-0.5 text-xs text-ink-500">{{ $service->product?->name ?? 'Hosting' }} · Renews {{ $service->next_due_date?->format('M j, Y') ?? '—' }}</p>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="text-sm font-semibold text-ink-900">{{ wedo_money((float) $service->amount, $currency) }}</span>
                                    <a href="{{ route('portal.services.show', $service->id) }}" class="wedo-btn-secondary wedo-btn-sm">Manage</a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-panel>

            <x-panel title="Recent invoices" subtitle="Your latest billing activity">
                <x-slot:actions>
                    <a href="{{ route('portal.invoices.index') }}" class="wedo-btn-secondary wedo-btn-sm">View all</a>
                </x-slot:actions>

                @if ($invoices->isEmpty())
                    <div class="p-5">
                        <x-empty-state icon="invoice" title="No invoices yet" description="Invoices will appear here when you place an order." />
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="wedo-table">
                            <thead><tr><th>Invoice</th><th>Due</th><th>Status</th><th class="text-right">Total</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($invoices as $invoice)
                                    <tr>
                                        <td class="font-semibold text-ink-900">{{ $invoice->number }}</td>
                                        <td>{{ $invoice->due_date?->format('M j, Y') }}</td>
                                        <td><x-badge :color="$invoice->statusColor()">{{ $invoice->statusLabel() }}</x-badge></td>
                                        <td class="text-right font-semibold"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td>
                                        <td class="text-right"><a href="{{ route('portal.invoices.show', $invoice->id) }}" class="wedo-link text-xs">View</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-panel>
        </div>

        <div class="space-y-6">
            <x-panel title="Domains" subtitle="Expiring soon">
                @if ($domains->isEmpty())
                    <div class="p-5">
                        <x-empty-state icon="globe" title="No domains" description="Register a domain to complete your website." />
                    </div>
                @else
                    <div class="divide-y divide-ink-100">
                        @foreach ($domains as $domain)
                            <div class="flex items-center justify-between px-5 py-3.5">
                                <div>
                                    <p class="text-sm font-semibold text-ink-900">{{ $domain->domain }}</p>
                                    <p class="text-xs text-ink-500">Expires {{ $domain->expiry_date?->format('M j, Y') ?? '—' }}</p>
                                </div>
                                <x-badge :color="$domain->statusColor()">{{ ucfirst($domain->status) }}</x-badge>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-panel>

            <x-panel title="Need a hand?">
                <div class="space-y-3 p-5">
                    <p class="text-sm text-ink-500">Our support team responds to most tickets within a few hours.</p>
                    <a href="{{ route('portal.support.index') }}" class="wedo-btn-dark w-full justify-center"><x-icon name="lifebuoy" class="size-4" /> Open a ticket</a>
                    <a href="{{ route('store.domains') }}" class="wedo-btn-secondary w-full justify-center"><x-icon name="globe" class="size-4" /> Register a domain</a>
                </div>
            </x-panel>
        </div>
    </div>
</div>
