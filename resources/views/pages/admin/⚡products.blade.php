<?php

use App\Models\BillingCycle;
use App\Models\Product;
use App\Models\Server;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Products')] class extends Component
{
    public bool $showModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $description = '';

    public string $type = 'hosting';

    public ?int $serverId = null;

    public string $whmPackage = '';

    public string $billingCycle = 'monthly';

    public string $price = '';

    public string $setupFee = '0';

    public bool $featured = false;

    public bool $active = true;

    public string $featuresText = '';

    public array $prices = [];

    public string $search = '';

    public function openCreate(): void
    {
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'description', 'serverId', 'whmPackage', 'price', 'featured', 'featuresText', 'prices']);
        $this->type = 'hosting';
        $this->billingCycle = 'monthly';
        $this->price = '';
        $this->setupFee = '0';
        $this->active = true;
        $this->showModal = true;
    }

    public function openEdit(int $id): void
    {
        $product = Product::with('prices')->findOrFail($id);
        $this->resetValidation();
        $this->editingId = $product->id;
        $this->name = $product->name;
        $this->description = (string) $product->description;
        $this->type = $product->type;
        $this->serverId = $product->server_id;
        $this->whmPackage = (string) $product->whm_package;
        $this->billingCycle = $product->billing_cycle;
        $this->price = (string) $product->price;
        $this->setupFee = (string) $product->setup_fee;
        $this->featured = (bool) $product->featured;
        $this->active = (bool) $product->active;
        $this->featuresText = implode(', ', $product->features ?? []);
        $this->prices = [];
        foreach ($product->prices as $row) {
            $this->prices[$row->cycle] = (string) $row->price;
        }
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->validate([
            'name' => 'required|string|max:120',
            'type' => 'required|in:hosting,reseller,vps,addon',
            'billingCycle' => 'required|in:'.implode(',', array_keys(BillingCycle::CYCLES)),
            'price' => 'required|numeric|min:0',
            'setupFee' => 'nullable|numeric|min:0',
            'serverId' => 'nullable|exists:servers,id',
            'prices.*' => 'nullable|numeric|min:0',
        ]);

        DB::transaction(function () {
            $data = [
                'name' => $this->name,
                'description' => $this->description ?: null,
                'type' => $this->type,
                'server_id' => $this->serverId ?: null,
                'whm_package' => $this->whmPackage ?: null,
                'billing_cycle' => $this->billingCycle,
                'price' => $this->price,
                'setup_fee' => $this->setupFee ?: 0,
                'featured' => $this->featured,
                'active' => $this->active,
                'features' => collect(explode(',', $this->featuresText))->map(fn ($f) => trim($f))->filter()->values()->all(),
            ];

            if ($this->editingId) {
                $product = Product::findOrFail($this->editingId);
                $product->update($data);
                AuditLogger::record('product.updated', $product, 'Product updated');
            } else {
                $product = Product::create($data);
                AuditLogger::record('product.created', $product, 'Product created');
            }

            foreach (BillingCycle::CYCLES as $cycle => $meta) {
                $value = $this->prices[$cycle] ?? null;

                if ($value === null || $value === '') {
                    $product->prices()->where('cycle', $cycle)->delete();

                    continue;
                }

                $product->prices()->updateOrCreate(
                    ['cycle' => $cycle],
                    ['price' => $value, 'active' => true],
                );
            }
        });

        $this->showModal = false;
        session()->flash('success', $this->editingId ? 'Product updated.' : 'Product created.');
    }

    public function toggleActive(int $id): void
    {
        $product = Product::findOrFail($id);
        $product->update(['active' => ! $product->active]);
        AuditLogger::record('product.status_changed', $product, 'Active set to '.($product->active ? 'yes' : 'no'));
    }

    public function delete(int $id): void
    {
        $product = Product::withCount('services')->findOrFail($id);

        if ($product->services_count > 0) {
            session()->flash('error', 'This product has active services and cannot be deleted. Deactivate it instead.');

            return;
        }

        $product->delete();
        AuditLogger::record('product.deleted', null, 'Product '.$product->name.' deleted');
        session()->flash('success', 'Product deleted.');
    }

    public function with(): array
    {
        $query = Product::query()->with('server')->withCount('services')->orderBy('sort_order')->orderBy('name');

        if ($this->search !== '') {
            $query->where('name', 'like', '%'.$this->search.'%');
        }

        return [
            'products' => $query->get(),
            'servers' => Server::query()->orderBy('name')->get(),
            'cycles' => BillingCycle::CYCLES,
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Products" subtitle="Configure hosting plans, pricing and WHM packages." eyebrow="Platform">
        <x-slot:actions>
            <button wire:click="openCreate" class="wedo-btn-primary"><x-icon name="plus" class="size-4" /> New product</button>
        </x-slot:actions>
    </x-page-header>

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif
    @if (session('error')) <x-alert type="error">{{ session('error') }}</x-alert> @endif

    <x-panel>
        <div class="border-b border-ink-100 p-4">
            <label class="relative block w-full max-w-sm">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search products…" class="wedo-input pl-9">
            </label>
        </div>

        @if ($products->isEmpty())
            <div class="p-4">
                <x-empty-state icon="database" title="No products yet" description="Create your first hosting plan to start selling.">
                    <x-slot:action><button wire:click="openCreate" class="wedo-btn-primary wedo-btn-sm">Create product</button></x-slot:action>
                </x-empty-state>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="wedo-table">
                    <thead>
                        <tr><th>Product</th><th>Type</th><th>Server</th><th>Price</th><th>Services</th><th>Status</th><th class="text-right">Actions</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($products as $product)
                            <tr>
                                <td>
                                    <p class="text-sm font-semibold text-ink-900">{{ $product->name }}</p>
                                    <p class="text-xs text-ink-400">{{ $product->whm_package ?: 'No WHM package' }}</p>
                                </td>
                                <td>{{ $product->typeLabel() }}</td>
                                <td>{{ $product->server?->name ?? '—' }}</td>
                                <td>
                                    <span class="font-semibold text-ink-900">{{ wedo_money((float) $product->price) }}</span>
                                    <span class="text-xs text-ink-400">/{{ strtolower(BillingCycle::label($product->billing_cycle)) }}</span>
                                </td>
                                <td><span class="wedo-badge border-ink-200 bg-ink-50 text-ink-600">{{ $product->services_count }}</span></td>
                                <td>
                                    <button wire:click="toggleActive({{ $product->id }})">
                                        <x-badge :color="$product->active ? 'green' : 'zinc'">{{ $product->active ? 'Active' : 'Hidden' }}</x-badge>
                                    </button>
                                </td>
                                <td class="text-right">
                                    <div class="flex justify-end gap-1">
                                        <button wire:click="openEdit({{ $product->id }})" class="rounded-lg p-1.5 text-ink-400 hover:bg-ink-100 hover:text-ink-700" title="Edit"><x-icon name="edit" class="size-4" /></button>
                                        <button wire:click="delete({{ $product->id }})" wire:confirm="Delete this product?" class="rounded-lg p-1.5 text-ink-400 hover:bg-red-50 hover:text-red-600" title="Delete"><x-icon name="trash" class="size-4" /></button>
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
        <x-modal :title="$editingId ? 'Edit product' : 'New product'" :open="true" width="max-w-3xl">
            <form wire:submit="save" class="space-y-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Product name</label>
                        <input wire:model="name" type="text" class="wedo-input" placeholder="Business Hosting">
                        @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Description</label>
                        <textarea wire:model="description" rows="2" class="wedo-input"></textarea>
                    </div>
                    <div>
                        <label class="wedo-label">Type</label>
                        <select wire:model="type" class="wedo-select">
                            <option value="hosting">Shared hosting</option>
                            <option value="reseller">Reseller hosting</option>
                            <option value="vps">VPS</option>
                            <option value="addon">Add-on</option>
                        </select>
                    </div>
                    <div>
                        <label class="wedo-label">Default billing cycle</label>
                        <select wire:model="billingCycle" class="wedo-select">
                            @foreach ($cycles as $key => $meta)
                                <option value="{{ $key }}">{{ $meta['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="wedo-label">Base price</label>
                        <input wire:model="price" type="number" step="0.01" min="0" class="wedo-input" placeholder="9.99">
                        @error('price') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Setup fee</label>
                        <input wire:model="setupFee" type="number" step="0.01" min="0" class="wedo-input">
                    </div>
                    <div>
                        <label class="wedo-label">WHM server</label>
                        <select wire:model="serverId" class="wedo-select">
                            <option value="">No server (manual)</option>
                            @foreach ($servers as $server)
                                <option value="{{ $server->id }}">{{ $server->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="wedo-label">WHM package name</label>
                        <input wire:model="whmPackage" type="text" class="wedo-input" placeholder="default">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Features (comma separated)</label>
                        <input wire:model="featuresText" type="text" class="wedo-input" placeholder="Free SSL, Daily backups, 24/7 support">
                    </div>
                </div>

                <div class="rounded-xl border border-ink-200 p-4">
                    <p class="text-sm font-semibold text-ink-900">Billing cycle pricing</p>
                    <p class="mt-0.5 text-xs text-ink-500">Leave blank to hide a cycle. Base price is used when no cycle price is set.</p>
                    <div class="mt-3 grid gap-3 sm:grid-cols-3">
                        @foreach ($cycles as $key => $meta)
                            <div>
                                <label class="wedo-label">{{ $meta['label'] }}</label>
                                <input wire:model="prices.{{ $key }}" type="number" step="0.01" min="0" class="wedo-input" placeholder="—">
                                @error('prices.'.$key) <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="flex flex-wrap gap-5">
                    <label class="flex items-center gap-2 text-sm font-medium text-ink-800">
                        <input type="checkbox" wire:model="active" class="size-4 rounded border-ink-300 text-wedo-500">
                        Visible in store
                    </label>
                    <label class="flex items-center gap-2 text-sm font-medium text-ink-800">
                        <input type="checkbox" wire:model="featured" class="size-4 rounded border-ink-300 text-wedo-500">
                        Featured plan
                    </label>
                </div>

                <div class="flex justify-end gap-2 border-t border-ink-100 pt-4">
                    <button type="button" wire:click="$set('showModal', false)" class="wedo-btn-secondary">Cancel</button>
                    <button type="submit" class="wedo-btn-primary" wire:loading.attr="disabled">Save product</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
