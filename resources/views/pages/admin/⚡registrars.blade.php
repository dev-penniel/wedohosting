<?php

use App\Models\Registrar;
use App\Models\TldPrice;
use App\Services\AuditLogger;
use App\Services\Registrar\RegistrarManager;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Registrars')] class extends Component
{
    public bool $showModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $driver = 'sandbox';

    public string $username = '';

    public string $apiKey = '';

    public string $apiSecret = '';

    public bool $sandbox = true;

    public bool $active = true;

    public string $defaultMargin = '20';

    public string $nameservers = '';

    public string $notes = '';

    public ?int $tldRegistrarId = null;

    public array $tlds = [];

    public string $tldError = '';

    public string $tldSuccess = '';

    public function openCreate(): void
    {
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'username', 'apiKey', 'apiSecret', 'nameservers', 'notes']);
        $this->driver = 'sandbox';
        $this->sandbox = true;
        $this->active = true;
        $this->defaultMargin = '20';
        $this->showModal = true;
    }

    public function openEdit(int $id): void
    {
        $registrar = Registrar::findOrFail($id);
        $this->resetValidation();
        $this->editingId = $registrar->id;
        $this->name = $registrar->name;
        $this->driver = $registrar->driver;
        $this->username = (string) $registrar->username;
        $this->apiKey = '';
        $this->apiSecret = '';
        $this->sandbox = (bool) $registrar->sandbox;
        $this->active = (bool) $registrar->active;
        $this->defaultMargin = (string) $registrar->default_margin;
        $this->nameservers = implode("\n", $registrar->nameservers ?? []);
        $this->notes = (string) $registrar->notes;
        $this->showModal = true;
    }

    public function save(): void
    {
        $existing = $this->editingId ? Registrar::find($this->editingId) : null;
        $isDna = $this->driver === 'domainnameapi';

        $this->validate([
            'name' => 'required|string|max:120',
            'driver' => 'required|in:sandbox,namecheap,domainnameapi',
            'defaultMargin' => 'required|numeric|min:0|max:500',
            'username' => $isDna && ! $existing?->username ? 'required|string|max:255' : 'nullable|string|max:255',
            'apiKey' => $isDna && ! $existing?->api_key ? 'required|string|max:2000' : 'nullable|string|max:2000',
            'nameservers' => $isDna ? 'required|string' : 'nullable|string',
        ], [
            'username.required' => 'The reseller ID (GUID) is required for DomainNameAPI.',
            'apiKey.required' => 'The API key is required for DomainNameAPI.',
            'nameservers.required' => 'Add at least one default name server for DomainNameAPI.',
        ]);

        $nameservers = collect(preg_split('/[\r\n,]+/', $this->nameservers) ?: [])
            ->map(fn ($value) => trim((string) $value))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $data = [
            'name' => $this->name,
            'driver' => $this->driver,
            'username' => $this->username ?: null,
            'sandbox' => $this->sandbox,
            'active' => $this->active,
            'default_margin' => $this->defaultMargin,
            'nameservers' => $nameservers ?: null,
            'notes' => $this->notes ?: null,
        ];

        if ($this->apiKey !== '') {
            $data['api_key'] = $this->apiKey;
        }
        if ($this->apiSecret !== '') {
            $data['api_secret'] = $this->apiSecret;
        }

        if ($this->editingId) {
            $registrar = Registrar::findOrFail($this->editingId);
            $registrar->update($data);
        } else {
            $registrar = Registrar::create($data);
        }

        AuditLogger::record('registrar.saved', $registrar, 'Registrar saved');
        $this->showModal = false;
        session()->flash('success', 'Registrar saved.');
    }

    public function openTlds(int $id): void
    {
        $registrar = Registrar::with('tldPrices')->findOrFail($id);
        $this->tldRegistrarId = $registrar->id;
        $this->tldError = '';
        $this->tldSuccess = '';
        $this->tlds = $registrar->tldPrices->map(fn ($tld) => [
            'tld' => $tld->tld,
            'register_price' => (string) $tld->register_price,
            'renew_price' => (string) $tld->renew_price,
            'transfer_price' => (string) $tld->transfer_price,
            'margin_percent' => (string) $tld->margin_percent,
            'active' => (bool) $tld->active,
        ])->values()->all();

        if (empty($this->tlds)) {
            $this->addTld();
        }
    }

    public function addTld(): void
    {
        $this->tlds[] = [
            'tld' => '',
            'register_price' => '',
            'renew_price' => '',
            'transfer_price' => '',
            'margin_percent' => $this->defaultMargin,
            'active' => true,
        ];
    }

    public function removeTld(int $index): void
    {
        unset($this->tlds[$index]);
        $this->tlds = array_values($this->tlds);
    }

    public function saveTlds(): void
    {
        $this->validate([
            'tlds.*.tld' => 'required|string|max:30',
            'tlds.*.register_price' => 'required|numeric|min:0',
            'tlds.*.renew_price' => 'required|numeric|min:0',
            'tlds.*.transfer_price' => 'nullable|numeric|min:0',
            'tlds.*.margin_percent' => 'nullable|numeric|min:0|max:500',
        ]);

        $registrar = Registrar::findOrFail($this->tldRegistrarId);

        DB::transaction(function () use ($registrar) {
            $registrar->tldPrices()->delete();

            foreach ($this->tlds as $row) {
                $registrar->tldPrices()->create([
                    'tld' => ltrim(strtolower(trim($row['tld'])), '.'),
                    'register_price' => $row['register_price'],
                    'renew_price' => $row['renew_price'],
                    'transfer_price' => $row['transfer_price'] ?: 0,
                    'margin_percent' => $row['margin_percent'] ?: 0,
                    'active' => (bool) ($row['active'] ?? false),
                ]);
            }
        });

        AuditLogger::record('registrar.tlds_updated', $registrar, 'TLD pricing updated');
        $this->tldSuccess = 'TLD pricing saved.';
    }

    public function closeTlds(): void
    {
        $this->tldRegistrarId = null;
        $this->tlds = [];
    }

    public function testConnection(int $id, RegistrarManager $registrars): void
    {
        $registrar = Registrar::findOrFail($id);

        try {
            $ok = $registrars->driver($registrar)->testConnection();
            session()->flash($ok ? 'success' : 'error', $ok ? 'Registrar connection successful.' : 'Registrar connection failed.');
        } catch (\Throwable $e) {
            session()->flash('error', 'Connection failed: '.$e->getMessage());
        }
    }

    public function toggleActive(int $id): void
    {
        $registrar = Registrar::findOrFail($id);
        $registrar->update(['active' => ! $registrar->active]);
    }

    public function with(): array
    {
        return [
            'registrars' => Registrar::query()->withCount(['domains', 'tldPrices'])->orderBy('name')->get(),
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Registrars" subtitle="Domain providers and TLD pricing with margins." eyebrow="Platform">
        <x-slot:actions>
            <button wire:click="openCreate" class="wedo-btn-primary"><x-icon name="plus" class="size-4" /> Add registrar</button>
        </x-slot:actions>
    </x-page-header>

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif
    @if (session('error')) <x-alert type="error">{{ session('error') }}</x-alert> @endif

    <div class="grid gap-4 md:grid-cols-2">
        @forelse ($registrars as $registrar)
            <div class="wedo-card p-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <p class="text-sm font-bold text-ink-900">{{ $registrar->name }}</p>
                            <x-badge :color="$registrar->active ? 'green' : 'zinc'">{{ $registrar->active ? 'Active' : 'Disabled' }}</x-badge>
                            @if ($registrar->sandbox)<x-badge color="amber">Sandbox</x-badge>@endif
                        </div>
                        <p class="mt-1 text-xs text-ink-500">{{ $registrar->driverLabel() }} · margin {{ rtrim(rtrim(number_format((float) $registrar->default_margin, 2), '0'), '.') }}%</p>
                    </div>
                    <button wire:click="toggleActive({{ $registrar->id }})" class="wedo-btn-ghost wedo-btn-sm">{{ $registrar->active ? 'Disable' : 'Enable' }}</button>
                </div>

                <dl class="mt-4 grid grid-cols-3 gap-3 border-t border-ink-100 pt-4 text-xs">
                    <div><dt class="text-ink-400">Domains</dt><dd class="mt-0.5 font-semibold text-ink-800">{{ $registrar->domains_count }}</dd></div>
                    <div><dt class="text-ink-400">TLDs</dt><dd class="mt-0.5 font-semibold text-ink-800">{{ $registrar->tldPrices_count }}</dd></div>
                    <div><dt class="text-ink-400">API user</dt><dd class="mt-0.5 truncate font-semibold text-ink-800">{{ $registrar->username ?: '—' }}</dd></div>
                </dl>

                <div class="mt-4 flex flex-wrap gap-2">
                    <button wire:click="openTlds({{ $registrar->id }})" class="wedo-btn-primary wedo-btn-sm">TLD pricing</button>
                    <button wire:click="testConnection({{ $registrar->id }})" class="wedo-btn-secondary wedo-btn-sm">Test</button>
                    <button wire:click="openEdit({{ $registrar->id }})" class="wedo-btn-secondary wedo-btn-sm">Edit</button>
                </div>
            </div>
        @empty
            <div class="md:col-span-2">
                <x-empty-state icon="globe" title="No registrars yet" description="Connect DomainNameAPI or Namecheap, or use the sandbox driver to start registering domains.">
                    <x-slot:action><button wire:click="openCreate" class="wedo-btn-primary wedo-btn-sm">Add registrar</button></x-slot:action>
                </x-empty-state>
            </div>
        @endforelse
    </div>

    @if ($showModal)
        <x-modal :title="$editingId ? 'Edit registrar' : 'Add registrar'" :open="true" width="max-w-2xl">
            <form wire:submit="save" class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Registrar name</label>
                        <input wire:model="name" type="text" class="wedo-input" placeholder="{{ $driver === 'domainnameapi' ? 'DomainNameAPI' : 'Namecheap' }}">
                        @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Driver</label>
                        <select wire:model.live="driver" class="wedo-select">
                            <option value="sandbox">Sandbox (test)</option>
                            <option value="domainnameapi">DomainNameAPI (DNA Reseller)</option>
                            <option value="namecheap">Namecheap</option>
                        </select>
                        @error('driver') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Default margin (%)</label>
                        <input wire:model="defaultMargin" type="number" step="0.01" class="wedo-input">
                        @error('defaultMargin') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">{{ $driver === 'domainnameapi' ? 'Reseller ID (GUID)' : 'API username' }}</label>
                        <input wire:model="username" type="text" class="wedo-input" placeholder="{{ $driver === 'domainnameapi' ? 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx' : '' }}">
                        @error('username') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">{{ $driver === 'domainnameapi' ? 'API key (' . ($sandbox ? 'test' : 'live') . ')' : 'API key' }}</label>
                        <input wire:model="apiKey" type="password" class="wedo-input" autocomplete="new-password" placeholder="{{ $editingId ? 'Leave blank to keep' : ($driver === 'domainnameapi' ? 'Sent as X-API-KEY' : '') }}">
                        @error('apiKey') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    @if ($driver !== 'domainnameapi')
                        <div class="sm:col-span-2">
                            <label class="wedo-label">API secret</label>
                            <input wire:model="apiSecret" type="password" class="wedo-input" autocomplete="new-password" placeholder="{{ $editingId ? 'Leave blank to keep' : 'API secret / token' }}">
                        </div>
                    @endif
                    @if ($driver === 'domainnameapi')
                        <div class="sm:col-span-2">
                            <label class="wedo-label">Default name servers</label>
                            <textarea wire:model="nameservers" rows="3" class="wedo-input font-mono text-xs" placeholder="ns1.wedo.test&#10;ns2.wedo.test"></textarea>
                            <p class="mt-1 text-xs text-ink-500">One host per line. Sent with every new domain registration.</p>
                            @error('nameservers') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs leading-relaxed text-amber-800 sm:col-span-2">
                            <p class="font-semibold">DomainNameAPI setup</p>
                            <p class="mt-1">In the reseller panel go to <strong>Developer → API &amp; Access</strong>, whitelist this server's public IP, then copy your <strong>Reseller ID (GUID)</strong> and <strong>API key</strong>. Leave <em>Test environment</em> checked to use <code>ote.domainresellerapi.com</code> with your test key; uncheck for live at <code>api.domainresellerapi.com</code>. DNS zone editing is only available live. <a href="https://www.domainnameapi.com/docs/" target="_blank" rel="noopener" class="underline">API documentation</a></p>
                        </div>
                    @endif
                    <div class="flex items-center gap-5 sm:col-span-2">
                        <label class="flex items-center gap-2 text-sm font-medium text-ink-800">
                            <input type="checkbox" wire:model="sandbox" class="size-4 rounded border-ink-300 text-wedo-500"> {{ $driver === 'domainnameapi' ? 'Test environment (OTE)' : 'Sandbox mode' }}
                        </label>
                        <label class="flex items-center gap-2 text-sm font-medium text-ink-800">
                            <input type="checkbox" wire:model="active" class="size-4 rounded border-ink-300 text-wedo-500"> Active
                        </label>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Notes</label>
                        <textarea wire:model="notes" rows="2" class="wedo-input"></textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t border-ink-100 pt-4">
                    <button type="button" wire:click="$set('showModal', false)" class="wedo-btn-secondary">Cancel</button>
                    <button type="submit" class="wedo-btn-primary">Save registrar</button>
                </div>
            </form>
        </x-modal>
    @endif

    @if ($tldRegistrarId)
        <x-modal title="TLD pricing" description="Set wholesale prices and retail margins per extension." :open="true" width="max-w-4xl">
            @if ($tldError) <x-alert type="error" class="mb-4">{{ $tldError }}</x-alert> @endif
            @if ($tldSuccess) <x-alert type="success" class="mb-4">{{ $tldSuccess }}</x-alert> @endif

            <div class="space-y-2">
                <div class="hidden grid-cols-12 gap-2 px-1 text-[11px] font-semibold uppercase tracking-wide text-ink-400 sm:grid">
                    <span class="col-span-2">TLD</span>
                    <span class="col-span-2">Register</span>
                    <span class="col-span-2">Renew</span>
                    <span class="col-span-2">Transfer</span>
                    <span class="col-span-2">Margin %</span>
                    <span class="col-span-1">Active</span>
                    <span class="col-span-1"></span>
                </div>
                @foreach ($tlds as $index => $row)
                    <div class="grid grid-cols-2 items-start gap-2 sm:grid-cols-12" wire:key="tld-{{ $index }}">
                        <div class="col-span-2 sm:col-span-2">
                            <div class="flex items-center rounded-xl border border-ink-200 bg-white focus-within:border-wedo-500">
                                <span class="pl-3 text-sm text-ink-400">.</span>
                                <input wire:model="tlds.{{ $index }}.tld" class="w-full rounded-xl border-0 px-1 py-2.5 text-sm outline-none" placeholder="com">
                            </div>
                            @error('tlds.'.$index.'.tld') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <input wire:model="tlds.{{ $index }}.register_price" type="number" step="0.01" class="wedo-input sm:col-span-2" placeholder="Register">
                        <input wire:model="tlds.{{ $index }}.renew_price" type="number" step="0.01" class="wedo-input sm:col-span-2" placeholder="Renew">
                        <input wire:model="tlds.{{ $index }}.transfer_price" type="number" step="0.01" class="wedo-input sm:col-span-2" placeholder="Transfer">
                        <input wire:model="tlds.{{ $index }}.margin_percent" type="number" step="0.01" class="wedo-input sm:col-span-2" placeholder="Margin">
                        <label class="flex items-center justify-center py-2.5 sm:col-span-1">
                            <input type="checkbox" wire:model="tlds.{{ $index }}.active" class="size-4 rounded border-ink-300 text-wedo-500">
                        </label>
                        <button type="button" wire:click="removeTld({{ $index }})" class="rounded-lg p-2 text-ink-400 hover:bg-red-50 hover:text-red-600 sm:col-span-1">
                            <x-icon name="trash" class="size-4" />
                        </button>
                    </div>
                    @error('tlds.'.$index.'.register_price') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                @endforeach
            </div>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-ink-100 pt-4">
                <button type="button" wire:click="addTld" class="wedo-btn-secondary wedo-btn-sm"><x-icon name="plus" class="size-4" /> Add TLD</button>
                <div class="flex gap-2">
                    <button type="button" wire:click="closeTlds" class="wedo-btn-ghost">Close</button>
                    <button type="button" wire:click="saveTlds" class="wedo-btn-primary" wire:loading.attr="disabled">Save pricing</button>
                </div>
            </div>
        </x-modal>
    @endif
</div>
