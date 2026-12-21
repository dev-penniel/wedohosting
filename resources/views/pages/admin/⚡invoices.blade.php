<?php

use App\Models\BillingCycle;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Setting;
use App\Services\Billing\InvoiceService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Invoices')] class extends Component
{
    public string $search = '';

    public string $status = 'all';

    public bool $showModal = false;

    public ?int $clientId = null;

    public array $items = [];

    public string $dueDays = '7';

    public string $notes = '';

    public function openCreate(): void
    {
        $this->resetValidation();
        $this->reset(['clientId', 'notes']);
        $this->items = [['description' => '', 'quantity' => '1', 'unit_price' => '']];
        $this->dueDays = (string) Setting::get('invoice_due_days', 7);
        $this->showModal = true;
    }

    public function addItem(): void
    {
        $this->items[] = ['description' => '', 'quantity' => '1', 'unit_price' => ''];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function save(InvoiceService $invoices)
    {
        $this->validate([
            'clientId' => 'required|exists:clients,id',
            'items.*.description' => 'required|string|max:190',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
            'dueDays' => 'required|integer|min:0|max:365',
        ]);

        $client = Client::findOrFail($this->clientId);

        $invoice = $invoices->createForClient($client, collect($this->items)->map(fn ($item) => [
            'description' => $item['description'],
            'quantity' => (float) $item['quantity'],
            'unit_price' => (float) $item['unit_price'],
            'type' => 'manual',
        ])->all(), [
            'due_days' => (int) $this->dueDays,
            'notes' => $this->notes ?: null,
            'currency' => $client->currency,
        ]);

        $this->showModal = false;
        session()->flash('success', 'Invoice '.$invoice->number.' created.');

        return redirect()->route('admin.invoices.show', $invoice->id);
    }

    public function with(): array
    {
        $query = Invoice::query()->with('client')->latest('issue_date')->latest('id');

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('number', 'like', '%'.$this->search.'%')
                    ->orWhereHas('client', fn ($c) => $c->where('email', 'like', '%'.$this->search.'%')
                        ->orWhere('first_name', 'like', '%'.$this->search.'%')
                        ->orWhere('last_name', 'like', '%'.$this->search.'%'));
            });
        }

        if ($this->status !== 'all') {
            if ($this->status === 'unpaid') {
                $query->whereIn('status', ['unpaid', 'partially_paid', 'overdue']);
            } else {
                $query->where('status', $this->status);
            }
        }

        $currency = wedo_default_currency();
        $outstanding = Invoice::where('currency', $currency)->whereIn('status', ['unpaid', 'partially_paid', 'overdue']);

        return [
            'invoices' => $query->take(200)->get(),
            'clients' => Client::query()->orderBy('first_name')->get(),
            'counts' => [
                'all' => Invoice::count(),
                'unpaid' => Invoice::whereIn('status', ['unpaid', 'partially_paid', 'overdue'])->count(),
                'paid' => Invoice::where('status', 'paid')->count(),
                'overdue' => Invoice::where('status', 'overdue')->count(),
            ],
            'outstanding' => (float) (clone $outstanding)->sum('total') - (float) (clone $outstanding)->sum('amount_paid'),
            'currency' => $currency,
            'taxRate' => (float) Setting::get('default_tax_rate', 0),
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Invoices" subtitle="Create, send and reconcile invoices for every client." eyebrow="Billing">
        <x-slot:actions>
            <button wire:click="openCreate" class="wedo-btn-primary"><x-icon name="plus" class="size-4" /> New invoice</button>
        </x-slot:actions>
    </x-page-header>

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Outstanding" :value="wedo_money($outstanding, $currency)" icon="currency" hint="Unpaid balance" />
        <x-stat-card label="Unpaid" :value="$counts['unpaid']" icon="invoice" hint="Awaiting payment" />
        <x-stat-card label="Overdue" :value="$counts['overdue']" icon="alert" hint="Past due date" />
        <x-stat-card label="Paid" :value="$counts['paid']" icon="check" hint="Settled invoices" />
    </div>

    <x-panel>
        <div class="flex flex-col gap-3 border-b border-ink-100 p-4 sm:flex-row sm:items-center">
            <label class="relative w-full max-w-sm">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search invoice or client…" class="wedo-input pl-9">
            </label>
            <select wire:model.live="status" class="wedo-select w-full sm:w-44">
                <option value="all">All statuses</option>
                <option value="unpaid">Unpaid</option>
                <option value="paid">Paid</option>
                <option value="draft">Draft</option>
                <option value="cancelled">Cancelled</option>
                <option value="refunded">Refunded</option>
            </select>
        </div>

        @if ($invoices->isEmpty())
            <div class="p-4"><x-empty-state icon="invoice" title="No invoices found" description="Create an invoice or wait for an order to be placed." /></div>
        @else
            <div class="overflow-x-auto">
                <table class="wedo-table">
                    <thead>
                        <tr><th>Invoice</th><th>Client</th><th>Issued</th><th>Due</th><th>Status</th><th class="text-right">Total</th><th class="text-right">Balance</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($invoices as $invoice)
                            <tr>
                                <td><a href="{{ route('admin.invoices.show', $invoice->id) }}" class="text-sm font-semibold text-ink-900 hover:text-wedo-600">{{ $invoice->number }}</a></td>
                                <td><a href="{{ route('admin.clients.show', $invoice->client_id) }}" class="text-sm text-ink-700 hover:text-wedo-600">{{ $invoice->client?->displayName() }}</a></td>
                                <td>{{ $invoice->issue_date?->format('M j, Y') }}</td>
                                <td>{{ $invoice->due_date?->format('M j, Y') }}</td>
                                <td><x-badge :color="$invoice->statusColor()">{{ $invoice->statusLabel() }}</x-badge></td>
                                <td class="text-right"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td>
                                <td class="text-right font-semibold"><x-money :amount="$invoice->balance()" :currency="$invoice->currency" /></td>
                                <td class="text-right"><a href="{{ route('admin.invoices.show', $invoice->id) }}" class="wedo-link text-xs">View</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-panel>

    @if ($showModal)
        <x-modal title="Create invoice" :open="true" width="max-w-3xl">
            <form wire:submit="save" class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="wedo-label">Client</label>
                        <select wire:model="clientId" class="wedo-select">
                            <option value="">Select client…</option>
                            @foreach ($clients as $client)
                                <option value="{{ $client->id }}">{{ $client->displayName() }} — {{ $client->email }}</option>
                            @endforeach
                        </select>
                        @error('clientId') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Due in (days)</label>
                        <input wire:model="dueDays" type="number" min="0" class="wedo-input">
                        @error('dueDays') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="rounded-xl border border-ink-200">
                    <div class="hidden grid-cols-12 gap-2 border-b border-ink-100 px-3 py-2 text-[11px] font-semibold uppercase tracking-wide text-ink-400 sm:grid">
                        <span class="col-span-7">Description</span>
                        <span class="col-span-2">Qty</span>
                        <span class="col-span-2">Unit price</span>
                        <span class="col-span-1"></span>
                    </div>
                    <div class="space-y-2 p-3">
                        @foreach ($items as $index => $item)
                            <div class="grid grid-cols-12 items-start gap-2" wire:key="item-{{ $index }}">
                                <div class="col-span-12 sm:col-span-7">
                                    <input wire:model="items.{{ $index }}.description" class="wedo-input" placeholder="Hosting plan — January">
                                    @error('items.'.$index.'.description') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                                <input wire:model="items.{{ $index }}.quantity" type="number" step="0.01" min="0.01" class="wedo-input col-span-4 sm:col-span-2" placeholder="1">
                                <input wire:model="items.{{ $index }}.unit_price" type="number" step="0.01" min="0" class="wedo-input col-span-6 sm:col-span-2" placeholder="0.00">
                                <button type="button" wire:click="removeItem({{ $index }})" class="col-span-2 rounded-lg p-2 text-ink-400 hover:bg-red-50 hover:text-red-600 sm:col-span-1">
                                    <x-icon name="trash" class="size-4" />
                                </button>
                                @error('items.'.$index.'.unit_price') <p class="col-span-12 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                    <div class="flex items-center justify-between border-t border-ink-100 px-3 py-2">
                        <button type="button" wire:click="addItem" class="wedo-btn-ghost wedo-btn-sm"><x-icon name="plus" class="size-4" /> Add line</button>
                        <p class="text-xs text-ink-500">Tax ({{ $taxRate }}%) is applied automatically unless overridden.</p>
                    </div>
                </div>

                <div>
                    <label class="wedo-label">Notes</label>
                    <textarea wire:model="notes" rows="2" class="wedo-input" placeholder="Optional notes shown on the invoice"></textarea>
                </div>

                <div class="flex justify-end gap-2 border-t border-ink-100 pt-4">
                    <button type="button" wire:click="$set('showModal', false)" class="wedo-btn-secondary">Cancel</button>
                    <button type="submit" class="wedo-btn-primary" wire:loading.attr="disabled">Create invoice</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
