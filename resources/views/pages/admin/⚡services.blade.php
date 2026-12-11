<?php

use App\Jobs\ServerActionJob;
use App\Models\Client;
use App\Models\Product;
use App\Models\Service;
use App\Services\AuditLogger;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Services')] class extends Component
{
    public string $search = '';

    public string $status = 'all';

    public ?int $clientId = null;

    public function applyAction(int $id, string $action): void
    {
        $service = Service::with('server')->findOrFail($id);

        if ($action === 'provision' && $service->server) {
            \App\Jobs\ProvisionServiceJob::dispatch($service->id);
            session()->flash('success', 'Provisioning queued for '.$service->domain.'.');

            return;
        }

        if (in_array($action, ['suspend', 'unsuspend', 'terminate'], true)) {
            if ($service->server && $service->username) {
                ServerActionJob::dispatch($service->id, $action);
            } else {
                $updates = match ($action) {
                    'suspend' => ['status' => Service::STATUS_SUSPENDED, 'suspended_at' => now()],
                    'unsuspend' => ['status' => Service::STATUS_ACTIVE, 'suspended_at' => null],
                    'terminate' => ['status' => Service::STATUS_TERMINATED, 'terminated_at' => now()],
                };
                $service->update($updates);
            }

            AuditLogger::record('service.'.$action, $service, 'Manual '.$action.' from services list');
            session()->flash('success', 'Service '.$action.' action queued.');
        }
    }

    public function with(): array
    {
        $query = Service::query()->with(['client', 'product', 'server'])->latest();

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('domain', 'like', '%'.$this->search.'%')
                    ->orWhere('username', 'like', '%'.$this->search.'%')
                    ->orWhereHas('client', fn ($c) => $c->where('email', 'like', '%'.$this->search.'%')
                        ->orWhere('first_name', 'like', '%'.$this->search.'%')
                        ->orWhere('last_name', 'like', '%'.$this->search.'%'));
            });
        }

        if ($this->status !== 'all') {
            $query->where('status', $this->status);
        }

        if ($this->clientId) {
            $query->where('client_id', $this->clientId);
        }

        return [
            'services' => $query->take(200)->get(),
            'counts' => [
                'all' => Service::count(),
                'active' => Service::where('status', 'active')->count(),
                'suspended' => Service::where('status', 'suspended')->count(),
                'pending' => Service::where('status', 'pending')->count(),
                'terminated' => Service::whereIn('status', ['terminated', 'cancelled'])->count(),
            ],
            'clients' => Client::query()->orderBy('first_name')->get(),
            'products' => Product::query()->orderBy('name')->get(),
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Services" subtitle="Every hosting account across your WHM servers." eyebrow="Operations" />

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif
    @if (session('error')) <x-alert type="error">{{ session('error') }}</x-alert> @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Active" :value="$counts['active']" icon="check" hint="Provisioned accounts" />
        <x-stat-card label="Suspended" :value="$counts['suspended']" icon="alert" hint="Non-payment or manual" />
        <x-stat-card label="Pending" :value="$counts['pending']" icon="clock" hint="Awaiting provisioning" />
        <x-stat-card label="Total" :value="$counts['all']" icon="box" hint="All services" />
    </div>

    <x-panel>
        <div class="flex flex-col gap-3 border-b border-ink-100 p-4 lg:flex-row lg:items-center">
            <label class="relative w-full max-w-sm">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search domain, username, client…" class="wedo-input pl-9">
            </label>
            <select wire:model.live="status" class="wedo-select w-full lg:w-44">
                <option value="all">All statuses</option>
                <option value="active">Active</option>
                <option value="pending">Pending</option>
                <option value="suspended">Suspended</option>
                <option value="terminated">Terminated</option>
            </select>
            <select wire:model.live="clientId" class="wedo-select w-full lg:w-56">
                <option value="">All clients</option>
                @foreach ($clients as $client)
                    <option value="{{ $client->id }}">{{ $client->displayName() }}</option>
                @endforeach
            </select>
        </div>

        @if ($services->isEmpty())
            <div class="p-4"><x-empty-state icon="box" title="No services found" description="Adjust your filters or wait for your first order." /></div>
        @else
            <div class="overflow-x-auto">
                <table class="wedo-table">
                    <thead>
                        <tr><th>Domain</th><th>Client</th><th>Product</th><th>Status</th><th>Next due</th><th class="text-right">Amount</th><th class="text-right">Actions</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($services as $service)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.services.show', $service->id) }}" class="text-sm font-semibold text-ink-900 hover:text-wedo-600">{{ $service->domain }}</a>
                                    <p class="text-xs text-ink-400">{{ $service->username ?: 'no username' }}</p>
                                </td>
                                <td>
                                    <a href="{{ route('admin.clients.show', $service->client_id) }}" class="text-sm text-ink-700 hover:text-wedo-600">{{ $service->client?->displayName() }}</a>
                                    <p class="text-xs text-ink-400">{{ $service->client?->email }}</p>
                                </td>
                                <td>{{ $service->product?->name ?? '—' }}</td>
                                <td><x-badge :color="$service->statusColor()">{{ $service->statusLabel() }}</x-badge></td>
                                <td>{{ $service->next_due_date?->format('M j, Y') ?? '—' }}</td>
                                <td class="text-right font-semibold"><x-money :amount="$service->amount" :currency="$service->client?->currency" /></td>
                                <td class="text-right">
                                    <div class="flex justify-end gap-1">
                                        @if ($service->status === 'pending')
                                            <button wire:click="applyAction({{ $service->id }}, 'provision')" class="rounded-lg p-1.5 text-ink-400 hover:bg-ink-100 hover:text-ink-700" title="Provision"><x-icon name="refresh" class="size-4" /></button>
                                        @endif
                                        @if ($service->status === 'active')
                                            <button wire:click="applyAction({{ $service->id }}, 'suspend')" wire:confirm="Suspend this service?" class="rounded-lg p-1.5 text-amber-500 hover:bg-amber-50" title="Suspend"><x-icon name="alert" class="size-4" /></button>
                                        @endif
                                        @if ($service->status === 'suspended')
                                            <button wire:click="applyAction({{ $service->id }}, 'unsuspend')" class="rounded-lg p-1.5 text-emerald-500 hover:bg-emerald-50" title="Unsuspend"><x-icon name="check" class="size-4" /></button>
                                        @endif
                                        <a href="{{ route('admin.services.show', $service->id) }}" class="rounded-lg p-1.5 text-ink-400 hover:bg-ink-100 hover:text-ink-700" title="Manage"><x-icon name="arrow-right" class="size-4" /></a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-panel>
</div>
