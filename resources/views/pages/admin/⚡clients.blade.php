<?php

use App\Models\Client;
use App\Models\Currency;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Clients')] class extends Component
{
    public string $search = '';

    public string $status = 'all';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $firstName = '';

    public string $lastName = '';

    public string $company = '';

    public string $email = '';

    public string $phone = '';

    public string $address1 = '';

    public string $city = '';

    public string $state = '';

    public string $country = 'ZA';

    public string $currency = 'ZAR';

    public string $clientStatus = 'active';

    public string $notes = '';

    public bool $createPortalUser = false;

    public string $password = '';

    public function openCreate(): void
    {
        $this->resetValidation();
        $this->reset(['editingId', 'firstName', 'lastName', 'company', 'email', 'phone', 'address1', 'city', 'state', 'notes', 'password', 'createPortalUser']);
        $this->country = 'ZA';
        $this->currency = wedo_default_currency();
        $this->clientStatus = 'active';
        $this->showModal = true;
    }

    public function openEdit(int $id): void
    {
        $client = Client::findOrFail($id);
        $this->resetValidation();
        $this->editingId = $client->id;
        $this->firstName = $client->first_name;
        $this->lastName = $client->last_name;
        $this->company = (string) $client->company;
        $this->email = $client->email;
        $this->phone = (string) $client->phone;
        $this->address1 = (string) $client->address1;
        $this->city = (string) $client->city;
        $this->state = (string) $client->state;
        $this->country = $client->country;
        $this->currency = $client->currency;
        $this->clientStatus = $client->status;
        $this->notes = (string) $client->notes;
        $this->createPortalUser = false;
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->currency = strtoupper(trim($this->currency));
        $this->country = strtoupper(trim($this->country));

        $this->validate([
            'firstName' => 'required|string|max:80',
            'lastName' => 'required|string|max:80',
            'email' => 'required|email|max:190',
            'phone' => 'nullable|string|max:40',
            'country' => 'required|string|size:2',
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'clientStatus' => 'required|in:active,inactive',
            'password' => $this->createPortalUser && ! $this->editingId ? 'required|string|min:8' : 'nullable',
        ]);

        DB::transaction(function () {
            $data = [
                'first_name' => $this->firstName,
                'last_name' => $this->lastName,
                'company' => $this->company ?: null,
                'email' => $this->email,
                'phone' => $this->phone ?: null,
                'address1' => $this->address1 ?: null,
                'city' => $this->city ?: null,
                'state' => $this->state ?: null,
                'country' => $this->country,
                'currency' => $this->currency,
                'status' => $this->clientStatus,
                'notes' => $this->notes ?: null,
            ];

            if ($this->editingId) {
                $client = Client::findOrFail($this->editingId);
                $client->update($data);
                AuditLogger::record('client.updated', $client, 'Client profile updated');
            } else {
                $client = Client::create($data);

                if ($this->createPortalUser && $this->password) {
                    $user = User::create([
                        'name' => trim($this->firstName.' '.$this->lastName),
                        'email' => $this->email,
                        'password' => Hash::make($this->password),
                        'role' => User::ROLE_CLIENT,
                        'phone' => $this->phone ?: null,
                        'is_active' => true,
                        'email_verified_at' => now(),
                    ]);
                    $client->update(['user_id' => $user->id]);
                }

                AuditLogger::record('client.created', $client, 'Client created');
            }
        });

        $this->showModal = false;
        session()->flash('success', $this->editingId ? 'Client updated.' : 'Client created.');
    }

    public function toggleStatus(int $id): void
    {
        $client = Client::findOrFail($id);
        $client->update(['status' => $client->status === 'active' ? 'inactive' : 'active']);
        AuditLogger::record('client.status_changed', $client, 'Status changed to '.$client->status);
    }

    public function with(): array
    {
        $query = Client::query()->withCount('services')->withSum(['invoices as due_total' => fn ($q) => $q->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])], 'total');

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('first_name', 'like', '%'.$this->search.'%')
                    ->orWhere('last_name', 'like', '%'.$this->search.'%')
                    ->orWhere('email', 'like', '%'.$this->search.'%')
                    ->orWhere('company', 'like', '%'.$this->search.'%')
                    ->orWhere('reference', 'like', '%'.$this->search.'%');
            });
        }

        if ($this->status !== 'all') {
            $query->where('status', $this->status);
        }

        $currencyOptions = Currency::query()->where('active', true)->orderByDesc('is_default')->orderBy('code')->pluck('code');

        if ($this->currency !== '') {
            $currencyOptions->push(strtoupper($this->currency));
        }

        $currencyOptions = $currencyOptions->filter()->unique()->values();
        if ($currencyOptions->isEmpty()) {
            $currencyOptions = collect(['ZAR', 'USD', 'GBP', 'EUR', 'NGN']);
        }

        return [
            'clients' => $query->latest()->get(),
            'total' => Client::count(),
            'active' => Client::where('status', 'active')->count(),
            'withServices' => Client::whereHas('services')->count(),
            'currencyOptions' => $currencyOptions,
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Clients" subtitle="Manage customer accounts, contacts and billing profiles." eyebrow="Operations">
        <x-slot:actions>
            <button wire:click="openCreate" class="wedo-btn-primary"><x-icon name="plus" class="size-4" /> New client</button>
        </x-slot:actions>
    </x-page-header>

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif

    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat-card label="Total clients" :value="$total" icon="users" hint="All accounts" />
        <x-stat-card label="Active" :value="$active" icon="check" hint="Enabled accounts" />
        <x-stat-card label="With services" :value="$withServices" icon="box" hint="Hosting customers" />
    </div>

    <x-panel>
        <div class="flex flex-col gap-3 border-b border-ink-100 p-4 sm:flex-row sm:items-center sm:justify-between">
            <label class="relative w-full max-w-sm">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search name, email, company…" class="wedo-input pl-9">
            </label>
            <select wire:model.live="status" class="wedo-select w-full sm:w-40">
                <option value="all">All statuses</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>
        </div>

        @if ($clients->isEmpty())
            <div class="p-4"><x-empty-state icon="users" title="No clients found" description="Try a different search or create your first client." /></div>
        @else
            <div class="overflow-x-auto">
                <table class="wedo-table">
                    <thead><tr><th>Client</th><th>Contact</th><th>Services</th><th>Status</th><th class="text-right">Outstanding</th><th class="text-right">Actions</th></tr></thead>
                    <tbody>
                        @foreach ($clients as $client)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.clients.show', $client->id) }}" class="flex items-center gap-3">
                                        <span class="flex size-9 items-center justify-center rounded-full bg-ink-100 text-xs font-bold text-ink-600">{{ strtoupper(substr($client->first_name, 0, 1).substr($client->last_name, 0, 1)) }}</span>
                                        <span>
                                            <span class="block text-sm font-semibold text-ink-900">{{ $client->displayName() }}</span>
                                            <span class="block text-xs text-ink-400">{{ $client->reference }}</span>
                                        </span>
                                    </a>
                                </td>
                                <td>
                                    <p class="text-sm text-ink-700">{{ $client->email }}</p>
                                    <p class="text-xs text-ink-400">{{ $client->phone ?: 'No phone' }}</p>
                                </td>
                                <td><span class="wedo-badge border-ink-200 bg-ink-50 text-ink-600">{{ $client->services_count }}</span></td>
                                <td>
                                    <button wire:click="toggleStatus({{ $client->id }})">
                                        <x-badge :color="$client->status === 'active' ? 'green' : 'zinc'">{{ ucfirst($client->status) }}</x-badge>
                                    </button>
                                </td>
                                <td class="text-right font-semibold"><x-money :amount="$client->due_total ?? 0" :currency="$client->currency" /></td>
                                <td class="text-right">
                                    <div class="flex justify-end gap-1">
                                        <button wire:click="openEdit({{ $client->id }})" class="rounded-lg p-1.5 text-ink-400 hover:bg-ink-100 hover:text-ink-700" title="Edit"><x-icon name="edit" class="size-4" /></button>
                                        <a href="{{ route('admin.clients.show', $client->id) }}" class="rounded-lg p-1.5 text-ink-400 hover:bg-ink-100 hover:text-ink-700" title="View"><x-icon name="arrow-right" class="size-4" /></a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-panel>

    @if ($showModal)
        <x-modal :title="$editingId ? 'Edit client' : 'New client'" :open="true" width="max-w-2xl">
            <form wire:submit="save" class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="wedo-label">First name</label>
                        <input wire:model="firstName" type="text" class="wedo-input">
                        @error('firstName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Last name</label>
                        <input wire:model="lastName" type="text" class="wedo-input">
                        @error('lastName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Company</label>
                        <input wire:model="company" type="text" class="wedo-input">
                    </div>
                    <div>
                        <label class="wedo-label">Email</label>
                        <input wire:model="email" type="email" class="wedo-input">
                        @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Phone</label>
                        <input wire:model="phone" type="text" class="wedo-input">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Address</label>
                        <input wire:model="address1" type="text" class="wedo-input">
                    </div>
                    <div>
                        <label class="wedo-label">City</label>
                        <input wire:model="city" type="text" class="wedo-input">
                    </div>
                    <div>
                        <label class="wedo-label">State</label>
                        <input wire:model="state" type="text" class="wedo-input">
                    </div>
                    <div>
                        <label class="wedo-label">Country</label>
                        <select wire:model="country" class="wedo-select">
                            @foreach (['ZA' => 'South Africa', 'NG' => 'Nigeria', 'GH' => 'Ghana', 'KE' => 'Kenya', 'GB' => 'United Kingdom', 'US' => 'United States', 'CA' => 'Canada'] as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="wedo-label">Currency</label>
                        <select wire:model="currency" class="wedo-select">
                            @foreach ($currencyOptions as $code)
                                <option value="{{ $code }}">{{ $code }} — {{ wedo_currency_symbol($code) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="wedo-label">Status</label>
                        <select wire:model="clientStatus" class="wedo-select">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="wedo-label">Internal notes</label>
                    <textarea wire:model="notes" rows="2" class="wedo-input"></textarea>
                </div>

                @if (! $editingId)
                    <div class="rounded-xl border border-ink-200 p-4">
                        <label class="flex items-center gap-2 text-sm font-medium text-ink-800">
                            <input type="checkbox" wire:model.live="createPortalUser" class="size-4 rounded border-ink-300 text-wedo-500">
                            Create a client portal login
                        </label>
                        @if ($createPortalUser)
                            <div class="mt-3">
                                <label class="wedo-label">Temporary password</label>
                                <input wire:model="password" type="text" class="wedo-input" placeholder="At least 8 characters">
                                @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>
                        @endif
                    </div>
                @endif

                <div class="flex justify-end gap-2 border-t border-ink-100 pt-4">
                    <button type="button" wire:click="$set('showModal', false)" class="wedo-btn-secondary">Cancel</button>
                    <button type="submit" class="wedo-btn-primary" wire:loading.attr="disabled">Save client</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
