<?php

use App\Models\Domain;
use App\Services\Registrar\RegistrarManager;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('My domains')] class extends Component
{
    public ?int $dnsDomainId = null;

    public array $dnsRecords = [];

    public string $dnsError = '';

    public string $dnsSuccess = '';

    public function toggleAutoRenew(int $id): void
    {
        $domain = $this->domain($id);
        $domain->update(['auto_renew' => ! $domain->auto_renew]);
        session()->flash('success', 'Auto-renew preference updated.');
    }

    public function openDns(int $id, RegistrarManager $registrars): void
    {
        $domain = $this->domain($id);
        $this->dnsDomainId = $domain->id;
        $this->dnsError = '';
        $this->dnsSuccess = '';

        if (! $domain->registrar) {
            $this->dnsError = 'No registrar is assigned to this domain yet.';

            return;
        }

        try {
            $this->dnsRecords = collect($registrars->driver($domain->registrar)->getDns($domain->domain))
                ->map(fn ($record) => [
                    'type' => $record['type'] ?? $record['RecordType'] ?? 'A',
                    'name' => $record['name'] ?? $record['HostName'] ?? '@',
                    'value' => $record['value'] ?? $record['Address'] ?? '',
                    'ttl' => (int) ($record['ttl'] ?? $record['TTL'] ?? 3600),
                ])->values()->all();
        } catch (\Throwable $e) {
            $this->dnsError = 'Could not load DNS records: '.$e->getMessage();
        }

        if (empty($this->dnsRecords)) {
            $this->dnsRecords = [['type' => 'A', 'name' => '@', 'value' => '', 'ttl' => 3600]];
        }
    }

    public function addDnsRecord(): void
    {
        $this->dnsRecords[] = ['type' => 'A', 'name' => '@', 'value' => '', 'ttl' => 3600];
    }

    public function removeDnsRecord(int $index): void
    {
        unset($this->dnsRecords[$index]);
        $this->dnsRecords = array_values($this->dnsRecords);
    }

    public function saveDns(RegistrarManager $registrars): void
    {
        $domain = $this->domain($this->dnsDomainId);

        $this->validate([
            'dnsRecords.*.type' => 'required|in:A,AAAA,CNAME,MX,TXT,NS,SRV',
            'dnsRecords.*.name' => 'required|string|max:100',
            'dnsRecords.*.value' => 'required|string|max:255',
            'dnsRecords.*.ttl' => 'required|integer|min:60|max:86400',
        ]);

        try {
            $registrars->driver($domain->registrar)->setDns($domain->domain, $this->dnsRecords);
            $this->dnsSuccess = 'DNS records saved. Changes can take up to 30 minutes to propagate.';
        } catch (\Throwable $e) {
            $this->dnsError = 'Could not save DNS records: '.$e->getMessage();
        }
    }

    public function closeDns(): void
    {
        $this->dnsDomainId = null;
        $this->dnsRecords = [];
    }

    protected function domain(int $id): Domain
    {
        return auth()->user()->client->domains()->with('registrar')->findOrFail($id);
    }

    public function with(): array
    {
        return ['domains' => auth()->user()->client->domains()->with('registrar')->orderBy('domain')->get()];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="My domains" subtitle="Manage renewals, privacy and DNS records for your domains." eyebrow="Client area">
        <x-slot:actions>
            <a href="{{ route('store.domains') }}" class="wedo-btn-primary"><x-icon name="plus" class="size-4" /> Register domain</a>
        </x-slot:actions>
    </x-page-header>

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif

    @if ($domains->isEmpty())
        <x-empty-state icon="globe" title="No domains yet" description="Search for your next domain name and register it in minutes.">
            <x-slot:action><a href="{{ route('store.domains') }}" class="wedo-btn-primary wedo-btn-sm">Search domains</a></x-slot:action>
        </x-empty-state>
    @else
        <x-panel>
            <div class="overflow-x-auto">
                <table class="wedo-table">
                    <thead><tr><th>Domain</th><th>Status</th><th>Registration</th><th>Expiry</th><th>Auto-renew</th><th class="text-right">Actions</th></tr></thead>
                    <tbody>
                        @foreach ($domains as $domain)
                            <tr>
                                <td class="font-semibold text-ink-900">{{ $domain->domain }}</td>
                                <td><x-badge :color="$domain->statusColor()">{{ ucfirst($domain->status) }}</x-badge></td>
                                <td>{{ $domain->registration_date?->format('M j, Y') ?? '—' }}</td>
                                <td>{{ $domain->expiry_date?->format('M j, Y') ?? '—' }}</td>
                                <td>
                                    <button wire:click="toggleAutoRenew({{ $domain->id }})" class="inline-flex items-center gap-2 text-xs font-medium {{ $domain->auto_renew ? 'text-emerald-600' : 'text-ink-400' }}">
                                        <span class="relative inline-flex h-5 w-9 items-center rounded-full transition {{ $domain->auto_renew ? 'bg-emerald-500' : 'bg-ink-200' }}">
                                            <span class="inline-block size-4 rounded-full bg-white shadow transition {{ $domain->auto_renew ? 'translate-x-4' : 'translate-x-0.5' }}"></span>
                                        </span>
                                        {{ $domain->auto_renew ? 'On' : 'Off' }}
                                    </button>
                                </td>
                                <td class="text-right">
                                    <button wire:click="openDns({{ $domain->id }})" class="wedo-btn-secondary wedo-btn-sm">DNS</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-panel>
    @endif

    @if ($dnsDomainId)
        <x-modal :title="'DNS records'" :description="'Manage records for '.\App\Models\Domain::find($dnsDomainId)?->domain" :open="true" width="max-w-3xl">
            @if ($dnsError) <x-alert type="error" class="mb-4">{{ $dnsError }}</x-alert> @endif
            @if ($dnsSuccess) <x-alert type="success" class="mb-4">{{ $dnsSuccess }}</x-alert> @endif

            <div class="space-y-2">
                @foreach ($dnsRecords as $index => $record)
                    <div class="grid grid-cols-12 items-start gap-2" wire:key="dns-{{ $index }}">
                        <select wire:model="dnsRecords.{{ $index }}.type" class="wedo-select col-span-3">
                            @foreach (['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'NS', 'SRV'] as $type)
                                <option value="{{ $type }}">{{ $type }}</option>
                            @endforeach
                        </select>
                        <input wire:model="dnsRecords.{{ $index }}.name" class="wedo-input col-span-3" placeholder="name">
                        <input wire:model="dnsRecords.{{ $index }}.value" class="wedo-input col-span-4" placeholder="value">
                        <input wire:model="dnsRecords.{{ $index }}.ttl" type="number" class="wedo-input col-span-1" placeholder="TTL">
                        <button type="button" wire:click="removeDnsRecord({{ $index }})" class="col-span-1 rounded-lg p-2 text-ink-400 hover:bg-red-50 hover:text-red-600">
                            <x-icon name="trash" class="size-4" />
                        </button>
                    </div>
                    @error('dnsRecords.'.$index.'.value') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                @endforeach
            </div>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-2">
                <button type="button" wire:click="addDnsRecord" class="wedo-btn-secondary wedo-btn-sm"><x-icon name="plus" class="size-4" /> Add record</button>
                <div class="flex gap-2">
                    <button type="button" wire:click="closeDns" class="wedo-btn-ghost">Close</button>
                    <button type="button" wire:click="saveDns" class="wedo-btn-primary" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="saveDns">Save records</span>
                        <span wire:loading wire:target="saveDns">Saving…</span>
                    </button>
                </div>
            </div>
        </x-modal>
    @endif
</div>
