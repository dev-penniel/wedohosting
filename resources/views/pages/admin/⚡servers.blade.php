<?php

use App\Jobs\SyncServerJob;
use App\Models\Server;
use App\Services\AuditLogger;
use App\Services\Whm\WhmClient;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Servers')] class extends Component
{
    public bool $showModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $hostname = '';

    public string $port = '2087';

    public string $username = 'root';

    public string $apiToken = '';

    public bool $useSsl = true;

    public bool $verifySsl = true;

    public bool $active = true;

    public string $maxAccounts = '';

    public string $nameserver1 = '';

    public string $nameserver2 = '';

    public string $nameserver3 = '';

    public string $nameserver4 = '';

    public string $notes = '';

    public function openCreate(): void
    {
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'hostname', 'apiToken', 'maxAccounts', 'nameserver1', 'nameserver2', 'nameserver3', 'nameserver4', 'notes']);
        $this->port = '2087';
        $this->username = 'root';
        $this->useSsl = true;
        $this->verifySsl = true;
        $this->active = true;
        $this->showModal = true;
    }

    public function openEdit(int $id): void
    {
        $server = Server::findOrFail($id);
        $this->resetValidation();
        $this->editingId = $server->id;
        $this->name = $server->name;
        $this->hostname = $server->hostname;
        $this->port = (string) $server->port;
        $this->username = $server->username;
        $this->apiToken = '';
        $this->useSsl = (bool) $server->use_ssl;
        $this->verifySsl = (bool) ($server->verify_ssl ?? true);
        $this->active = (bool) $server->active;
        $this->maxAccounts = (string) ($server->max_accounts ?? '');
        $this->nameserver1 = (string) $server->nameserver1;
        $this->nameserver2 = (string) $server->nameserver2;
        $this->nameserver3 = (string) $server->nameserver3;
        $this->nameserver4 = (string) $server->nameserver4;
        $this->notes = (string) $server->notes;
        $this->showModal = true;
    }

    public function save(bool $testAfterSave = false): void
    {
        $this->hostname = trim($this->hostname);
        $this->username = trim($this->username);
        $this->apiToken = trim($this->apiToken);

        // Accept values pasted from the browser, e.g. "https://whm.example.com:2087/".
        $parsed = WhmClient::parseHostname($this->hostname);
        if ($parsed['hostname'] !== '') {
            $this->hostname = $parsed['hostname'];
            if ($parsed['port']) {
                $this->port = (string) $parsed['port'];
            }
            if ($parsed['secure'] !== null) {
                $this->useSsl = $parsed['secure'];
            }
        }

        $this->validate([
            'name' => 'required|string|max:120',
            'hostname' => ['required', 'string', 'max:190', 'regex:/^[A-Za-z0-9._:\[\]-]+$/'],
            'port' => 'required|integer|min:1|max:65535',
            'username' => 'required|string|max:80',
            'apiToken' => $this->editingId ? 'nullable|string' : 'required|string',
            'maxAccounts' => 'nullable|integer|min:0',
        ]);

        $data = [
            'name' => $this->name,
            'hostname' => $this->hostname,
            'port' => (int) $this->port,
            'username' => $this->username,
            'use_ssl' => $this->useSsl,
            'verify_ssl' => $this->verifySsl,
            'active' => $this->active,
            'max_accounts' => $this->maxAccounts !== '' ? (int) $this->maxAccounts : null,
            'nameserver1' => $this->nameserver1 ?: null,
            'nameserver2' => $this->nameserver2 ?: null,
            'nameserver3' => $this->nameserver3 ?: null,
            'nameserver4' => $this->nameserver4 ?: null,
            'notes' => $this->notes ?: null,
        ];

        if ($this->apiToken !== '') {
            $data['api_token'] = $this->apiToken;
        }

        if ($this->editingId) {
            $server = Server::findOrFail($this->editingId);
            $server->update($data);
            AuditLogger::record('server.updated', $server, 'Server updated');
        } else {
            $server = Server::create($data);
            AuditLogger::record('server.created', $server, 'Server created');
        }

        $this->showModal = false;

        if ($testAfterSave) {
            $this->testConnection($server->id);

            return;
        }

        session()->flash('success', 'Server saved. Run "Test" to verify the WHM connection.');
    }

    public function testConnection(int $id): void
    {
        $server = Server::findOrFail($id);

        try {
            $client = new WhmClient($server);
            $version = $client->serverVersion();
            $server->update([
                'status' => 'online',
                'last_checked_at' => now(),
            ]);
            AuditLogger::record('server.tested', $server, 'WHM connection successful');
            session()->flash('success', 'WHM connection successful'.($version !== 'unknown' ? " — cPanel & WHM {$version}." : '.'));
        } catch (\Throwable $e) {
            $server->update(['status' => 'offline', 'last_checked_at' => now()]);
            session()->flash('error', 'Connection failed: '.$e->getMessage());
        }
    }

    public function sync(int $id): void
    {
        SyncServerJob::dispatch($id);
        session()->flash('success', 'Server sync queued.');
    }

    public function toggleActive(int $id): void
    {
        $server = Server::findOrFail($id);
        $server->update(['active' => ! $server->active]);
    }

    public function delete(int $id): void
    {
        $server = Server::withCount(['services', 'products'])->findOrFail($id);

        if ($server->services_count > 0 || $server->products_count > 0) {
            session()->flash('error', 'This server is linked to services or products and cannot be deleted.');

            return;
        }

        $server->delete();
        session()->flash('success', 'Server removed.');
    }

    public function with(): array
    {
        return [
            'servers' => Server::query()->withCount('services')->orderBy('name')->get(),
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Servers" subtitle="WHM/cPanel nodes that provision and manage hosting accounts." eyebrow="Platform">
        <x-slot:actions>
            <button wire:click="openCreate" class="wedo-btn-primary"><x-icon name="plus" class="size-4" /> Add server</button>
        </x-slot:actions>
    </x-page-header>

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif
    @if (session('error')) <x-alert type="error">{{ session('error') }}</x-alert> @endif

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($servers as $server)
            <div class="wedo-card p-5">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <p class="truncate text-sm font-bold text-ink-900">{{ $server->name }}</p>
                            <x-badge :color="$server->statusColor()">{{ ucfirst($server->status) }}</x-badge>
                        </div>
                        <p class="mt-1 font-mono text-xs text-ink-500">{{ $server->hostname }}:{{ $server->port }}</p>
                    </div>
                    <button wire:click="toggleActive({{ $server->id }})">
                        <x-badge :color="$server->active ? 'green' : 'zinc'">{{ $server->active ? 'Enabled' : 'Disabled' }}</x-badge>
                    </button>
                </div>

                <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-ink-100 pt-4 text-xs">
                    <div><dt class="text-ink-400">Accounts</dt><dd class="mt-0.5 font-medium text-ink-800">{{ $server->services_count }}{{ $server->max_accounts ? ' / '.$server->max_accounts : '' }}</dd></div>
                    <div><dt class="text-ink-400">API user</dt><dd class="mt-0.5 font-medium text-ink-800">{{ $server->username }}</dd></div>
                    <div><dt class="text-ink-400">Connection</dt><dd class="mt-0.5 font-medium text-ink-800">{{ $server->use_ssl ? 'HTTPS' : 'HTTP' }} · {{ ($server->verify_ssl ?? true) ? 'verified TLS' : 'unverified TLS' }}</dd></div>
                    <div><dt class="text-ink-400">Last check</dt><dd class="mt-0.5 font-medium text-ink-800">{{ $server->last_checked_at?->diffForHumans() ?? 'Never' }}</dd></div>
                </dl>

                <div class="mt-4 flex flex-wrap gap-2">
                    <button wire:click="testConnection({{ $server->id }})" class="wedo-btn-secondary wedo-btn-sm" wire:loading.attr="disabled">Test</button>
                    <button wire:click="sync({{ $server->id }})" class="wedo-btn-secondary wedo-btn-sm">Sync</button>
                    <button wire:click="openEdit({{ $server->id }})" class="wedo-btn-dark wedo-btn-sm">Edit</button>
                    <button wire:click="delete({{ $server->id }})" wire:confirm="Remove this server?" class="wedo-btn-ghost wedo-btn-sm text-red-600">Remove</button>
                </div>
            </div>
        @empty
            <div class="md:col-span-2 xl:col-span-3">
                <x-empty-state icon="server" title="No servers configured" description="Add your first WHM server to automate hosting provisioning.">
                    <x-slot:action><button wire:click="openCreate" class="wedo-btn-primary wedo-btn-sm">Add server</button></x-slot:action>
                </x-empty-state>
            </div>
        @endforelse
    </div>

    @if ($showModal)
        <x-modal :title="$editingId ? 'Edit server' : 'Add server'" :open="true" width="max-w-2xl">
            <form wire:submit="save" class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Display name</label>
                        <input wire:model="name" type="text" class="wedo-input" placeholder="Lagos Node 01">
                        @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Hostname or WHM URL</label>
                        <input wire:model="hostname" type="text" class="wedo-input" placeholder="whm.example.com or https://whm.example.com:2087">
                        <p class="mt-1 text-xs text-ink-400">You can paste the full URL from your browser — scheme and port are detected automatically.</p>
                        @error('hostname') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">WHM port</label>
                        <input wire:model="port" type="number" class="wedo-input">
                        <p class="mt-1 text-xs text-ink-400">2087 for HTTPS (recommended) or 2086 for HTTP.</p>
                        @error('port') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">API username</label>
                        <input wire:model="username" type="text" class="wedo-input">
                        @error('username') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label class="wedo-label">API token {{ $editingId ? '(leave blank to keep)' : '' }}</label>
                        <input wire:model="apiToken" type="password" class="wedo-input" autocomplete="new-password" placeholder="Paste the API token from WHM">
                        <p class="mt-1 text-xs text-ink-400">Create one in WHM: <span class="font-medium text-ink-600">Home → Development → Manage API Tokens</span>. Use the token owner's username (for example <code>root</code> or a reseller).</p>
                        @error('apiToken') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Max accounts</label>
                        <input wire:model="maxAccounts" type="number" class="wedo-input" placeholder="Unlimited">
                    </div>
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 pb-1">
                        <label class="flex items-center gap-2 text-sm font-medium text-ink-800">
                            <input type="checkbox" wire:model="useSsl" class="size-4 rounded border-ink-300 text-wedo-500"> Use HTTPS
                        </label>
                        <label class="flex items-center gap-2 text-sm font-medium text-ink-800">
                            <input type="checkbox" wire:model="verifySsl" class="size-4 rounded border-ink-300 text-wedo-500"> Verify SSL certificate
                        </label>
                        <label class="flex items-center gap-2 text-sm font-medium text-ink-800">
                            <input type="checkbox" wire:model="active" class="size-4 rounded border-ink-300 text-wedo-500"> Active
                        </label>
                    </div>
                </div>

                <div class="rounded-xl border border-wedo-200 bg-wedo-50/60 p-4 text-xs leading-relaxed text-ink-600">
                    <p class="font-semibold text-ink-900">Connecting to WHM</p>
                    <ol class="mt-2 list-decimal space-y-1 pl-4">
                        <li>In WHM, open <span class="font-medium">Home → Development → Manage API Tokens</span> and create a token (copy it immediately — WHM only shows it once).</li>
                        <li>Enter the token owner's username (normally <code>root</code>) and paste the token here.</li>
                        <li>Keep HTTPS on port <code>2087</code>. Only disable <span class="font-medium">Verify SSL certificate</span> if WHM uses a self-signed certificate.</li>
                        <li>Make sure this server can reach your WHM host on port <code>2087</code> through any firewall or security group.</li>
                    </ol>
                </div>

                <div class="rounded-xl border border-ink-200 p-4">
                    <p class="text-sm font-semibold text-ink-900">Default nameservers</p>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <input wire:model="nameserver1" type="text" class="wedo-input" placeholder="ns1.wedo.test">
                        <input wire:model="nameserver2" type="text" class="wedo-input" placeholder="ns2.wedo.test">
                        <input wire:model="nameserver3" type="text" class="wedo-input" placeholder="ns3 (optional)">
                        <input wire:model="nameserver4" type="text" class="wedo-input" placeholder="ns4 (optional)">
                    </div>
                </div>

                <div>
                    <label class="wedo-label">Notes</label>
                    <textarea wire:model="notes" rows="2" class="wedo-input"></textarea>
                </div>

                <div class="flex flex-wrap justify-end gap-2 border-t border-ink-100 pt-4">
                    <button type="button" wire:click="$set('showModal', false)" class="wedo-btn-secondary">Cancel</button>
                    <button type="button" wire:click="save(true)" wire:loading.attr="disabled" class="wedo-btn-secondary">Save &amp; test connection</button>
                    <button type="submit" class="wedo-btn-primary" wire:loading.attr="disabled">Save server</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
