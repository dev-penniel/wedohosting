<?php

use App\Models\ActivityNote;
use App\Models\Client;
use App\Services\Billing\InvoiceService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Client details')] class extends Component
{
    public int $clientId;

    public bool $creditModal = false;

    public string $creditAmount = '';

    public string $creditDescription = 'Account credit';

    public string $note = '';

    public function mount(int $id): void
    {
        $this->clientId = Client::findOrFail($id)->id;
    }

    public function client(): Client
    {
        return Client::with(['contacts', 'user'])->findOrFail($this->clientId);
    }

    public function addCredit(InvoiceService $invoices): void
    {
        $this->validate([
            'creditAmount' => 'required|numeric|min:-100000|max:100000',
            'creditDescription' => 'required|string|max:160',
        ]);

        $invoices->addCredit($this->client(), (float) $this->creditAmount, $this->creditDescription);
        $this->reset(['creditAmount', 'creditDescription', 'creditModal']);
        $this->creditDescription = 'Account credit';
        session()->flash('success', 'Credit balance adjusted.');
    }

    public function addNote(): void
    {
        $this->validate(['note' => 'required|string|max:2000']);

        ActivityNote::create([
            'noteable_type' => Client::class,
            'noteable_id' => $this->clientId,
            'user_id' => auth()->id(),
            'note' => $this->note,
        ]);

        $this->note = '';
        session()->flash('success', 'Note added.');
    }

    public function toggleStatus(): void
    {
        $client = $this->client();
        $client->update(['status' => $client->status === 'active' ? 'inactive' : 'active']);
        session()->flash('success', 'Client status updated.');
    }

    public function with(): array
    {
        $client = $this->client();
        $currency = strtoupper((string) ($client->currency ?: wedo_default_currency()));

        return [
            'client' => $client,
            'currency' => $currency,
            'services' => $client->services()->with('product')->latest()->get(),
            'domains' => $client->domains()->latest()->get(),
            'invoices' => $client->invoices()->latest('issue_date')->take(10)->get(),
            'payments' => $client->payments()->with('invoice')->latest()->take(10)->get(),
            'tickets' => $client->tickets()->latest()->take(5)->get(),
            'notes' => ActivityNote::query()->where('noteable_type', Client::class)->where('noteable_id', $client->id)->latest()->get(),
            'outstanding' => $client->outstandingBalance(),
            'lifetime' => (float) $client->payments()->where('currency', $currency)->where('status', 'approved')->sum('amount'),
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex items-center gap-2 text-sm text-ink-500">
        <a href="{{ route('admin.clients.index') }}" class="hover:text-ink-900">Clients</a>
        <x-icon name="chevron-right" class="size-3.5" />
        <span class="font-medium text-ink-900">{{ $client->displayName() }}</span>
    </div>

    <x-page-header :title="$client->displayName()" :subtitle="$client->reference.' · '.$client->email">
        <x-slot:actions>
            <x-badge :color="$client->status === 'active' ? 'green' : 'zinc'">{{ ucfirst($client->status) }}</x-badge>
            <button wire:click="creditModal = true" class="wedo-btn-secondary">Add credit</button>
            <button wire:click="toggleStatus" class="wedo-btn-secondary">{{ $client->status === 'active' ? 'Disable' : 'Enable' }}</button>
        </x-slot:actions>
    </x-page-header>

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Lifetime paid" :value="wedo_money($lifetime, $currency)" icon="currency" hint="Approved payments" />
        <x-stat-card label="Outstanding" :value="wedo_money($outstanding, $currency)" icon="invoice" hint="Unpaid balance" />
        <x-stat-card label="Credit balance" :value="wedo_money((float) $client->credit_balance, $currency)" icon="credit-card" hint="Available credit" />
        <x-stat-card label="Active services" :value="$services->where('status', 'active')->count()" icon="box" hint="Hosting accounts" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-panel title="Services">
                @if ($services->isEmpty())
                    <div class="p-5"><p class="text-sm text-ink-500">No services assigned.</p></div>
                @else
                    <div class="overflow-x-auto">
                        <table class="wedo-table">
                            <thead><tr><th>Domain</th><th>Product</th><th>Status</th><th>Next due</th><th class="text-right">Amount</th></tr></thead>
                            <tbody>
                                @foreach ($services as $service)
                                    <tr>
                                        <td><a href="{{ route('admin.services.show', $service->id) }}" class="font-semibold text-ink-900 hover:text-wedo-600">{{ $service->domain }}</a></td>
                                        <td>{{ $service->product?->name ?? '—' }}</td>
                                        <td><x-badge :color="$service->statusColor()">{{ $service->statusLabel() }}</x-badge></td>
                                        <td>{{ $service->next_due_date?->format('M j, Y') ?? '—' }}</td>
                                        <td class="text-right font-semibold">{{ wedo_money((float) $service->amount, $currency) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-panel>

            <x-panel title="Invoices">
                @if ($invoices->isEmpty())
                    <div class="p-5"><p class="text-sm text-ink-500">No invoices yet.</p></div>
                @else
                    <div class="overflow-x-auto">
                        <table class="wedo-table">
                            <thead><tr><th>Invoice</th><th>Issued</th><th>Status</th><th class="text-right">Total</th><th class="text-right">Balance</th></tr></thead>
                            <tbody>
                                @foreach ($invoices as $invoice)
                                    <tr>
                                        <td><a href="{{ route('admin.invoices.show', $invoice->id) }}" class="font-semibold text-ink-900 hover:text-wedo-600">{{ $invoice->number }}</a></td>
                                        <td>{{ $invoice->issue_date?->format('M j, Y') }}</td>
                                        <td><x-badge :color="$invoice->statusColor()">{{ $invoice->statusLabel() }}</x-badge></td>
                                        <td class="text-right"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td>
                                        <td class="text-right font-semibold"><x-money :amount="$invoice->balance()" :currency="$invoice->currency" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-panel>

            <x-panel title="Payments">
                @if ($payments->isEmpty())
                    <div class="p-5"><p class="text-sm text-ink-500">No payments recorded.</p></div>
                @else
                    <div class="divide-y divide-ink-100">
                        @foreach ($payments as $payment)
                            <div class="flex items-center justify-between px-5 py-3.5">
                                <div>
                                    <p class="text-sm font-semibold text-ink-900">{{ $payment->reference }}</p>
                                    <p class="text-xs text-ink-500">{{ $payment->invoice?->number ?? 'No invoice' }} · {{ $payment->created_at->format('M j, Y') }}</p>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm font-semibold"><x-money :amount="$payment->amount" :currency="$payment->currency" /></p>
                                    <x-badge :color="$payment->statusColor()">{{ ucfirst($payment->status) }}</x-badge>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-panel>

            <x-panel title="Internal notes">
                <form wire:submit="addNote" class="border-b border-ink-100 p-5">
                    <textarea wire:model="note" rows="2" class="wedo-input" placeholder="Add an internal note about this client…"></textarea>
                    @error('note') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    <div class="mt-2 flex justify-end"><button type="submit" class="wedo-btn-dark wedo-btn-sm">Add note</button></div>
                </form>
                <div class="divide-y divide-ink-100">
                    @foreach ($notes as $activity)
                        <div class="px-5 py-3.5">
                            <p class="text-sm text-ink-700">{{ $activity->note }}</p>
                            <p class="mt-1 text-xs text-ink-400">{{ $activity->created_at->format('M j, Y g:ia') }}</p>
                        </div>
                    @endforeach
                    @if ($notes->isEmpty())
                        <p class="px-5 py-6 text-center text-sm text-ink-400">No notes yet.</p>
                    @endif
                </div>
            </x-panel>
        </div>

        <div class="space-y-6">
            <x-panel title="Contact details">
                <div class="space-y-3 p-5 text-sm">
                    <div><p class="text-xs text-ink-400">Email</p><p class="font-medium text-ink-900">{{ $client->email }}</p></div>
                    <div><p class="text-xs text-ink-400">Phone</p><p class="font-medium text-ink-900">{{ $client->phone ?: '—' }}</p></div>
                    <div><p class="text-xs text-ink-400">Company</p><p class="font-medium text-ink-900">{{ $client->company ?: '—' }}</p></div>
                    <div><p class="text-xs text-ink-400">Address</p><p class="font-medium text-ink-900">{{ collect([$client->address1, $client->city, $client->state, $client->country])->filter()->join(', ') ?: '—' }}</p></div>
                    <div><p class="text-xs text-ink-400">Portal login</p><p class="font-medium text-ink-900">{{ $client->user?->email ?? 'No portal account' }}</p></div>
                    <div><p class="text-xs text-ink-400">Client since</p><p class="font-medium text-ink-900">{{ $client->created_at->format('M j, Y') }}</p></div>
                </div>
            </x-panel>

            <x-panel title="Domains">
                @if ($domains->isEmpty())
                    <p class="px-5 py-6 text-center text-sm text-ink-400">No domains.</p>
                @else
                    <div class="divide-y divide-ink-100">
                        @foreach ($domains as $domain)
                            <div class="flex items-center justify-between px-5 py-3">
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

            <x-panel title="Support tickets">
                @if ($tickets->isEmpty())
                    <p class="px-5 py-6 text-center text-sm text-ink-400">No tickets.</p>
                @else
                    <div class="divide-y divide-ink-100">
                        @foreach ($tickets as $ticket)
                            <a href="{{ route('admin.support.show', $ticket->id) }}" class="flex items-center justify-between px-5 py-3 hover:bg-wedo-50/30">
                                <div>
                                    <p class="text-sm font-medium text-ink-900">{{ str($ticket->subject)->limit(30) }}</p>
                                    <p class="text-xs text-ink-500">{{ $ticket->number }}</p>
                                </div>
                                <x-badge :color="$ticket->statusColor()">{{ ucfirst($ticket->status) }}</x-badge>
                            </a>
                        @endforeach
                    </div>
                @endif
            </x-panel>
        </div>
    </div>

    @if ($creditModal)
        <x-modal title="Adjust credit balance" :open="true">
            <form wire:submit="addCredit" class="space-y-4">
                <div>
                    <label class="wedo-label">Amount</label>
                    <input wire:model="creditAmount" type="number" step="0.01" class="wedo-input" placeholder="e.g. 50.00 or -20.00">
                    <p class="mt-1 text-xs text-ink-400">Use a negative amount to debit the account.</p>
                    @error('creditAmount') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="wedo-label">Description</label>
                    <input wire:model="creditDescription" type="text" class="wedo-input">
                    @error('creditDescription') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('creditModal', false)" class="wedo-btn-secondary">Cancel</button>
                    <button type="submit" class="wedo-btn-primary">Apply credit</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
