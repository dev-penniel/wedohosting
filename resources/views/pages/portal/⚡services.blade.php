<?php

use App\Models\Service;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('My services')] class extends Component
{
    public string $status = 'all';

    public function with(): array
    {
        $client = auth()->user()->client;
        $query = $client->services()->with(['product', 'server'])->latest();
        $currency = strtoupper((string) ($client->currency ?: wedo_default_currency()));

        if ($this->status !== 'all') {
            $query->where('status', $this->status);
        }

        return [
            'services' => $query->get(),
            'currency' => $currency,
            'counts' => [
                'all' => auth()->user()->client->services()->count(),
                'active' => auth()->user()->client->services()->where('status', Service::STATUS_ACTIVE)->count(),
                'suspended' => auth()->user()->client->services()->where('status', Service::STATUS_SUSPENDED)->count(),
                'pending' => auth()->user()->client->services()->where('status', Service::STATUS_PENDING)->count(),
            ],
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="My services" subtitle="Manage your hosting accounts, credentials and renewals." eyebrow="Client area">
        <x-slot:actions>
            <a href="{{ route('store.hosting') }}" class="wedo-btn-primary"><x-icon name="plus" class="size-4" /> New service</a>
        </x-slot:actions>
    </x-page-header>

    <div class="flex flex-wrap gap-2">
        @foreach (['all' => 'All', 'active' => 'Active', 'pending' => 'Pending', 'suspended' => 'Suspended'] as $key => $label)
            <button wire:click="$set('status', '{{ $key }}')"
                    class="wedo-btn wedo-btn-sm {{ $status === $key ? 'bg-ink-900 text-white' : 'border border-ink-200 bg-white text-ink-600 hover:bg-ink-50' }}">
                {{ $label }} ({{ $counts[$key] }})
            </button>
        @endforeach
    </div>

    @if ($services->isEmpty())
        <x-empty-state icon="box" title="No services found" description="When you order hosting, your services will appear here.">
            <x-slot:action><a href="{{ route('store.hosting') }}" class="wedo-btn-primary wedo-btn-sm">Browse hosting</a></x-slot:action>
        </x-empty-state>
    @else
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($services as $service)
                <div class="wedo-card p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <p class="truncate text-sm font-bold text-ink-900">{{ $service->domain }}</p>
                                <x-badge :color="$service->statusColor()">{{ $service->statusLabel() }}</x-badge>
                            </div>
                            <p class="mt-1 text-xs text-ink-500">{{ $service->product?->name ?? 'Hosting' }}</p>
                        </div>
                        <span class="text-sm font-bold text-ink-900">{{ wedo_money((float) $service->amount, $currency) }}</span>
                    </div>

                    <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-ink-100 pt-4 text-xs">
                        <div><dt class="text-ink-400">Billing cycle</dt><dd class="mt-0.5 font-medium text-ink-800">{{ $service->cycleLabel() }}</dd></div>
                        <div><dt class="text-ink-400">Next due</dt><dd class="mt-0.5 font-medium text-ink-800">{{ $service->next_due_date?->format('M j, Y') ?? '—' }}</dd></div>
                        <div><dt class="text-ink-400">Server</dt><dd class="mt-0.5 font-medium text-ink-800">{{ $service->server?->name ?? 'Pending assignment' }}</dd></div>
                        <div><dt class="text-ink-400">Username</dt><dd class="mt-0.5 font-medium text-ink-800">{{ $service->username ?? '—' }}</dd></div>
                    </dl>

                    <a href="{{ route('portal.services.show', $service->id) }}" class="wedo-btn-secondary mt-4 w-full justify-center">Manage service</a>
                </div>
            @endforeach
        </div>
    @endif
</div>
