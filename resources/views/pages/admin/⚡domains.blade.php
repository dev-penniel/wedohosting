<?php

use App\Models\Client;
use App\Models\Domain;
use App\Models\Registrar;
use App\Services\AuditLogger;
use App\Services\Registrar\RegistrarManager;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Domains')] class extends Component
{
    public string $search = '';

    public string $status = 'all';

    public ?int $clientId = null;

    public function toggleAutoRenew(int $id): void
    {
        $domain = Domain::findOrFail($id);
        $domain->update(['auto_renew' => ! $domain->auto_renew]);
        session()->flash('success', 'Auto-renew updated.');
    }

    public function togglePrivacy(int $id): void
    {
        $domain = Domain::findOrFail($id);
        $domain->update(['privacy' => ! $domain->privacy]);
        AuditLogger::record('domain.privacy_changed', $domain, 'WHOIS privacy set to '.($domain->privacy ? 'on' : 'off'));
        session()->flash('success', 'Privacy setting updated.');
    }

    public function toggleLock(int $id): void
    {
        $domain = Domain::findOrFail($id);
        $domain->update(['locked' => ! $domain->locked]);
        session()->flash('success', 'Domain lock updated.');
    }

    public function renew(int $id, RegistrarManager $registrars): void
    {
        $domain = Domain::with('registrar')->findOrFail($id);

        try {
            if ($domain->registrar) {
                $registrars->driver($domain->registrar)->renew($domain->domain, 1);
            }

            $domain->update([
                'status' => 'active',
                'expiry_date' => ($domain->expiry_date && $domain->expiry_date->isFuture() ? $domain->expiry_date : now())->copy()->addYear()->toDateString(),
            ]);

            AuditLogger::record('domain.renewed', $domain, 'Domain renewed for 1 year');
            session()->flash('success', 'Domain renewed for 1 year.');
        } catch (\Throwable $e) {
            session()->flash('error', 'Renewal failed: '.$e->getMessage());
        }
    }

    public function sync(int $id, RegistrarManager $registrars): void
    {
        $domain = Domain::with('registrar')->findOrFail($id);

        if (! $domain->registrar) {
            session()->flash('error', 'No registrar assigned.');

            return;
        }

        try {
            $info = $registrars->driver($domain->registrar)->getInfo($domain->domain);
            $expiry = $info['expiry_date'] ?? $info['expirationDate'] ?? $info['expiry'] ?? null;

            if ($expiry) {
                $domain->update(['expiry_date' => \Illuminate\Support\Carbon::parse($expiry)->toDateString()]);
            }

            session()->flash('success', 'Domain synced with registrar.');
        } catch (\Throwable $e) {
            session()->flash('error', 'Sync failed: '.$e->getMessage());
        }
    }

    public function with(): array
    {
        $query = Domain::query()->with(['client', 'registrar'])->latest();

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('domain', 'like', '%'.$this->search.'%')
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
            'domains' => $query->take(300)->get(),
            'clients' => Client::query()->orderBy('first_name')->get(),
            'counts' => [
                'all' => Domain::count(),
                'active' => Domain::where('status', 'active')->count(),
                'expiring' => Domain::whereNotNull('expiry_date')->whereDate('expiry_date', '<=', now()->addDays(30))->count(),
                'expired' => Domain::whereDate('expiry_date', '<', now())->count(),
            ],
            'registrars' => Registrar::count(),
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Domains" subtitle="Registrations, renewals and DNS management across all clients." eyebrow="Operations">
        <x-slot:actions>
            <a href="{{ route('admin.registrars.index') }}" class="wedo-btn-secondary">Manage registrars</a>
        </x-slot:actions>
    </x-page-header>

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif
    @if (session('error')) <x-alert type="error">{{ session('error') }}</x-alert> @endif

    @if ($registrars === 0)
        <x-alert type="warning" title="No registrar configured">
            Add a registrar to enable domain registration and renewals. <a href="{{ route('admin.registrars.index') }}" class="font-semibold underline">Set it up</a>.
        </x-alert>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Total domains" :value="$counts['all']" icon="globe" hint="All registrations" />
        <x-stat-card label="Active" :value="$counts['active']" icon="check" hint="Live domains" />
        <x-stat-card label="Expiring (30d)" :value="$counts['expiring']" icon="calendar" hint="Renew soon" />
        <x-stat-card label="Expired" :value="$counts['expired']" icon="alert" hint="Past expiry" />
    </div>

    <x-panel>
        <div class="flex flex-col gap-3 border-b border-ink-100 p-4 lg:flex-row lg:items-center">
            <label class="relative w-full max-w-sm">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search domain or client…" class="wedo-input pl-9">
            </label>
            <select wire:model.live="status" class="wedo-select w-full lg:w-40">
                <option value="all">All statuses</option>
                <option value="active">Active</option>
                <option value="pending">Pending</option>
                <option value="expired">Expired</option>
                <option value="transferred">Transferred</option>
            </select>
            <select wire:model.live="clientId" class="wedo-select w-full lg:w-56">
                <option value="">All clients</option>
                @foreach ($clients as $client)
                    <option value="{{ $client->id }}">{{ $client->displayName() }}</option>
                @endforeach
            </select>
        </div>

        @if ($domains->isEmpty())
            <div class="p-4"><x-empty-state icon="globe" title="No domains found" description="Domains ordered by clients will appear here." /></div>
        @else
            <div class="overflow-x-auto">
                <table class="wedo-table">
                    <thead>
                        <tr><th>Domain</th><th>Client</th><th>Registrar</th><th>Status</th><th>Expiry</th><th>Auto-renew</th><th class="text-right">Actions</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($domains as $domain)
                            <tr>
                                <td>
                                    <p class="text-sm font-semibold text-ink-900">{{ $domain->domain }}</p>
                                    <p class="text-xs text-ink-400">{{ $domain->privacy ? 'Privacy on' : 'Privacy off' }} · {{ $domain->locked ? 'Locked' : 'Unlocked' }}</p>
                                </td>
                                <td>
                                    <a href="{{ route('admin.clients.show', $domain->client_id) }}" class="text-sm text-ink-700 hover:text-wedo-600">{{ $domain->client?->displayName() }}</a>
                                </td>
                                <td>{{ $domain->registrar?->name ?? '—' }}</td>
                                <td><x-badge :color="$domain->statusColor()">{{ ucfirst($domain->status) }}</x-badge></td>
                                <td>
                                    <span class="{{ $domain->expiry_date?->isPast() ? 'font-semibold text-red-600' : 'text-ink-700' }}">{{ $domain->expiry_date?->format('M j, Y') ?? '—' }}</span>
                                </td>
                                <td>
                                    <button wire:click="toggleAutoRenew({{ $domain->id }})" class="text-xs font-medium {{ $domain->auto_renew ? 'text-emerald-600' : 'text-ink-400' }}">
                                        {{ $domain->auto_renew ? 'On' : 'Off' }}
                                    </button>
                                </td>
                                <td class="text-right">
                                    <div class="flex justify-end gap-1">
                                        <button wire:click="renew({{ $domain->id }})" wire:confirm="Renew this domain for 1 year?" class="rounded-lg p-1.5 text-ink-400 hover:bg-ink-100 hover:text-ink-700" title="Renew 1 year"><x-icon name="refresh" class="size-4" /></button>
                                        <button wire:click="togglePrivacy({{ $domain->id }})" class="rounded-lg p-1.5 text-ink-400 hover:bg-ink-100 hover:text-ink-700" title="Toggle privacy"><x-icon name="lock" class="size-4" /></button>
                                        <button wire:click="sync({{ $domain->id }})" class="rounded-lg p-1.5 text-ink-400 hover:bg-ink-100 hover:text-ink-700" title="Sync with registrar"><x-icon name="database" class="size-4" /></button>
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
