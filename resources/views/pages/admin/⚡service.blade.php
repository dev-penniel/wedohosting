<?php

use App\Jobs\ProvisionServiceJob;
use App\Jobs\ServerActionJob;
use App\Models\BillingCycle;
use App\Models\Product;
use App\Models\Server;
use App\Models\Service;
use App\Services\AuditLogger;
use App\Services\Billing\InvoiceService;
use App\Services\Whm\WhmClient;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Service details')] class extends Component
{
    public int $serviceId;

    public bool $editModal = false;

    public string $domain = '';

    public ?int $productId = null;

    public ?int $serverId = null;

    public string $username = '';

    public string $password = '';

    public string $status = 'active';

    public string $billingCycle = 'monthly';

    public string $amount = '0';

    public string $nextDueDate = '';

    public string $notes = '';

    public string $showPassword = '';

    public array $summary = [];

    public string $summaryError = '';

    public function mount(int $id): void
    {
        $this->serviceId = Service::findOrFail($id)->id;
        $this->loadForm();
    }

    public function service(): Service
    {
        return Service::with(['client', 'product', 'server', 'order'])->findOrFail($this->serviceId);
    }

    public function loadForm(): void
    {
        $service = $this->service();
        $this->domain = $service->domain;
        $this->productId = $service->product_id;
        $this->serverId = $service->server_id;
        $this->username = (string) $service->username;
        $this->password = '';
        $this->status = $service->status;
        $this->billingCycle = $service->billing_cycle;
        $this->amount = (string) $service->amount;
        $this->nextDueDate = $service->next_due_date?->toDateString() ?? '';
        $this->notes = (string) $service->notes;
    }

    public function save(): void
    {
        $this->validate([
            'domain' => 'required|string|max:190',
            'productId' => 'nullable|exists:products,id',
            'serverId' => 'nullable|exists:servers,id',
            'username' => 'nullable|string|max:80',
            'status' => 'required|in:pending,active,suspended,terminated,cancelled',
            'billingCycle' => 'required|in:'.implode(',', array_keys(BillingCycle::CYCLES)),
            'amount' => 'required|numeric|min:0',
        ]);

        $data = [
            'domain' => $this->domain,
            'product_id' => $this->productId ?: null,
            'server_id' => $this->serverId ?: null,
            'username' => $this->username ?: null,
            'status' => $this->status,
            'billing_cycle' => $this->billingCycle,
            'amount' => $this->amount,
            'next_due_date' => $this->nextDueDate ?: null,
            'notes' => $this->notes ?: null,
        ];

        if ($this->password !== '') {
            $data['password'] = $this->password;
        }

        $service = $this->service();
        $service->update($data);

        AuditLogger::record('service.updated', $service, 'Service details updated');
        $this->password = '';
        $this->editModal = false;
        session()->flash('success', 'Service updated.');
    }

    public function runAction(string $action): void
    {
        $service = $this->service();

        if ($action === 'provision') {
            if (! $service->server) {
                session()->flash('error', 'Assign a server before provisioning.');

                return;
            }

            ProvisionServiceJob::dispatch($service->id);
            session()->flash('success', 'Provisioning queued.');
        }

        if (in_array($action, ['suspend', 'unsuspend', 'terminate'], true)) {
            if ($service->server && $service->username) {
                ServerActionJob::dispatch($service->id, $action);
            } else {
                $service->update(match ($action) {
                    'suspend' => ['status' => Service::STATUS_SUSPENDED, 'suspended_at' => now()],
                    'unsuspend' => ['status' => Service::STATUS_ACTIVE, 'suspended_at' => null],
                    'terminate' => ['status' => Service::STATUS_TERMINATED, 'terminated_at' => now()],
                });
            }

            AuditLogger::record('service.'.$action, $service, 'Action from service page');
            session()->flash('success', ucfirst($action).' action queued.');
        }

        $this->loadForm();
    }

    public function refreshSummary(): void
    {
        $service = $this->service();
        $this->summaryError = '';
        $this->summary = [];

        if (! $service->server || ! $service->username) {
            $this->summaryError = 'No server or username is assigned to this service.';

            return;
        }

        try {
            $this->summary = (new WhmClient($service->server))->accountSummary($service->username)['data'] ?? [];
        } catch (\Throwable $e) {
            $this->summaryError = 'Could not load WHM data: '.$e->getMessage();
        }
    }

    public function createInvoice(InvoiceService $invoices): void
    {
        $service = $this->service();
        $invoice = $invoices->createForService($service)->load('client');

        AuditLogger::record('invoice.created', $invoice, 'Manual invoice for service '.$service->domain);
        session()->flash('success', 'Invoice '.$invoice->number.' created.');
        $this->redirect(route('admin.invoices.show', $invoice->id));
    }

    public function with(): array
    {
        $service = $this->service();

        return [
            'service' => $service,
            'products' => Product::query()->orderBy('name')->get(),
            'servers' => Server::query()->orderBy('name')->get(),
            'invoices' => $service->client->invoices()
                ->whereHas('items', fn ($q) => $q->where('related_type', Service::class)->where('related_id', $service->id))
                ->latest('issue_date')->take(10)->get(),
            'cycles' => BillingCycle::CYCLES,
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex items-center gap-2 text-sm text-ink-500">
        <a href="{{ route('admin.services.index') }}" class="hover:text-ink-900">Services</a>
        <x-icon name="chevron-right" class="size-3.5" />
        <span class="font-medium text-ink-900">{{ $service->domain }}</span>
    </div>

    <x-page-header :title="$service->domain" :subtitle="'Client: '.$service->client?->displayName().' · '.$service->product?->name">
        <x-slot:actions>
            <x-badge :color="$service->statusColor()">{{ $service->statusLabel() }}</x-badge>
            <button wire:click="editModal = true" class="wedo-btn-secondary">Edit</button>
            <button wire:click="createInvoice" class="wedo-btn-dark">Create invoice</button>
        </x-slot:actions>
    </x-page-header>

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif
    @if (session('error')) <x-alert type="error">{{ session('error') }}</x-alert> @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-panel title="Service details">
                <dl class="grid gap-5 p-5 sm:grid-cols-2">
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Primary domain</dt><dd class="mt-1 text-sm font-semibold text-ink-900">{{ $service->domain }}</dd></div>
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Client</dt><dd class="mt-1 text-sm font-semibold"><a href="{{ route('admin.clients.show', $service->client_id) }}" class="hover:text-wedo-600">{{ $service->client?->displayName() }}</a></dd></div>
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Product</dt><dd class="mt-1 text-sm font-semibold text-ink-900">{{ $service->product?->name ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Server</dt><dd class="mt-1 text-sm font-semibold text-ink-900">{{ $service->server?->name ?? 'Unassigned' }}</dd></div>
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Billing cycle</dt><dd class="mt-1 text-sm font-semibold text-ink-900">{{ $service->cycleLabel() }}</dd></div>
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Recurring amount</dt><dd class="mt-1 text-sm font-semibold text-ink-900"><x-money :amount="$service->amount" :currency="$service->client?->currency" /></dd></div>
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Next due</dt><dd class="mt-1 text-sm font-semibold text-ink-900">{{ $service->next_due_date?->format('M j, Y') ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Registered</dt><dd class="mt-1 text-sm font-semibold text-ink-900">{{ $service->registration_date?->format('M j, Y') ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Username</dt><dd class="mt-1 font-mono text-sm font-semibold text-ink-900">{{ $service->username ?? '—' }}</dd></div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Password</dt>
                        <dd class="mt-1 flex items-center gap-2 font-mono text-sm font-semibold text-ink-900">
                            {{ $showPassword === 'shown' ? ($service->password ?: 'Not set') : '••••••••••' }}
                            <button wire:click="$set('showPassword', '{{ $showPassword === 'shown' ? '' : 'shown' }}')" class="wedo-btn-ghost wedo-btn-sm">{{ $showPassword === 'shown' ? 'Hide' : 'Show' }}</button>
                        </dd>
                    </div>
                </dl>
            </x-panel>

            <x-panel title="Actions" subtitle="Run server commands for this account">
                <div class="flex flex-wrap gap-2 p-5">
                    @if ($service->status === 'pending')
                        <button wire:click="runAction('provision')" class="wedo-btn-primary wedo-btn-sm">Provision account</button>
                    @endif
                    @if ($service->status === 'active')
                        <button wire:click="runAction('suspend')" wire:confirm="Suspend this account?" class="wedo-btn-secondary wedo-btn-sm">Suspend</button>
                    @endif
                    @if ($service->status === 'suspended')
                        <button wire:click="runAction('unsuspend')" class="wedo-btn-primary wedo-btn-sm">Unsuspend</button>
                    @endif
                    @if (! in_array($service->status, ['terminated', 'cancelled'], true))
                        <button wire:click="runAction('terminate')" wire:confirm="Terminate this account? This cannot be undone." class="wedo-btn-danger wedo-btn-sm">Terminate</button>
                    @endif
                    <button wire:click="refreshSummary" class="wedo-btn-secondary wedo-btn-sm">Load WHM summary</button>
                </div>

                @if ($summaryError)
                    <div class="px-5 pb-5"><x-alert type="error">{{ $summaryError }}</x-alert></div>
                @endif
                @if ($summary)
                    <div class="border-t border-ink-100 px-5 py-4">
                        <pre class="max-h-72 overflow-auto rounded-lg bg-ink-950 p-4 text-xs text-ink-200">{{ json_encode($summary, JSON_PRETTY_PRINT) }}</pre>
                    </div>
                @endif
            </x-panel>

            <x-panel title="Invoices" subtitle="Billing history for this service">
                @if ($invoices->isEmpty())
                    <p class="px-5 py-8 text-center text-sm text-ink-400">No invoices for this service.</p>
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
        </div>

        <div class="space-y-6">
            <x-panel title="Client">
                <div class="space-y-2 p-5 text-sm">
                    <p class="font-semibold text-ink-900">{{ $service->client?->displayName() }}</p>
                    <p class="text-ink-500">{{ $service->client?->email }}</p>
                    <p class="text-ink-500">{{ $service->client?->phone ?: 'No phone' }}</p>
                    <a href="{{ route('admin.clients.show', $service->client_id) }}" class="wedo-btn-secondary mt-2 w-full justify-center">View client</a>
                </div>
            </x-panel>

            <x-panel title="Order">
                @if ($service->order)
                    <div class="space-y-2 p-5 text-sm">
                        <a href="{{ route('admin.orders.show', $service->order->id) }}" class="font-semibold text-ink-900 hover:text-wedo-600">{{ $service->order->number }}</a>
                        <p class="text-xs text-ink-500">Placed {{ $service->order->created_at->format('M j, Y') }}</p>
                        <x-badge :color="$service->order->statusColor()">{{ ucfirst($service->order->status) }}</x-badge>
                    </div>
                @else
                    <p class="px-5 py-8 text-center text-sm text-ink-400">No linked order.</p>
                @endif
            </x-panel>

            <x-panel title="Internal notes">
                <div class="p-5">
                    <p class="whitespace-pre-line text-sm text-ink-600">{{ $service->notes ?: 'No notes recorded.' }}</p>
                </div>
            </x-panel>
        </div>
    </div>

    @if ($editModal)
        <x-modal title="Edit service" :open="true" width="max-w-2xl">
            <form wire:submit="save" class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Primary domain</label>
                        <input wire:model="domain" type="text" class="wedo-input">
                        @error('domain') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Product</label>
                        <select wire:model="productId" class="wedo-select">
                            <option value="">No product</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}">{{ $product->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="wedo-label">Server</label>
                        <select wire:model="serverId" class="wedo-select">
                            <option value="">No server</option>
                            @foreach ($servers as $server)
                                <option value="{{ $server->id }}">{{ $server->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="wedo-label">Username</label>
                        <input wire:model="username" type="text" class="wedo-input">
                    </div>
                    <div>
                        <label class="wedo-label">New password (optional)</label>
                        <input wire:model="password" type="text" class="wedo-input" autocomplete="new-password">
                    </div>
                    <div>
                        <label class="wedo-label">Status</label>
                        <select wire:model="status" class="wedo-select">
                            <option value="pending">Pending</option>
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                            <option value="terminated">Terminated</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                    </div>
                    <div>
                        <label class="wedo-label">Billing cycle</label>
                        <select wire:model="billingCycle" class="wedo-select">
                            @foreach ($cycles as $key => $meta)
                                <option value="{{ $key }}">{{ $meta['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="wedo-label">Recurring amount</label>
                        <input wire:model="amount" type="number" step="0.01" min="0" class="wedo-input">
                        @error('amount') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Next due date</label>
                        <input wire:model="nextDueDate" type="date" class="wedo-input">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Notes</label>
                        <textarea wire:model="notes" rows="2" class="wedo-input"></textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t border-ink-100 pt-4">
                    <button type="button" wire:click="$set('editModal', false)" class="wedo-btn-secondary">Cancel</button>
                    <button type="submit" class="wedo-btn-primary">Save changes</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
