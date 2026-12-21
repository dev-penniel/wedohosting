<?php

use App\Models\Service;
use App\Models\Ticket;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Service details')] class extends Component
{
    public int $serviceId;

    public bool $showPassword = false;

    public function mount(int $id): void
    {
        $service = auth()->user()->client->services()->findOrFail($id);
        $this->serviceId = $service->id;
    }

    public function requestCancellation(): void
    {
        $service = $this->service();

        $ticket = Ticket::create([
            'client_id' => $service->client_id,
            'number' => 'TKT-'.strtoupper(substr(uniqid(), -6)),
            'subject' => 'Cancellation request — '.$service->domain,
            'department' => 'billing',
            'priority' => 'normal',
            'status' => 'open',
            'last_reply_at' => now(),
        ]);

        $ticket->replies()->create([
            'user_id' => auth()->id(),
            'author_name' => auth()->user()->name,
            'message' => 'Please cancel the hosting service '.$service->domain.' at the end of the current billing period.',
            'is_staff' => false,
        ]);

        session()->flash('success', 'Your cancellation request has been submitted to support.');
        $this->redirect(route('portal.support.show', $ticket->id));
    }

    public function service(): Service
    {
        return auth()->user()->client->services()->with(['product', 'server'])->findOrFail($this->serviceId);
    }

    public function with(): array
    {
        $service = $this->service();

        return [
            'service' => $service,
            'currency' => strtoupper((string) ($service->client->currency ?: wedo_default_currency())),
            'invoices' => $service->client->invoices()
                ->whereHas('items', fn ($q) => $q->where('related_type', Service::class)->where('related_id', $service->id))
                ->latest('issue_date')->get(),
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex items-center gap-2 text-sm text-ink-500">
        <a href="{{ route('portal.services.index') }}" class="hover:text-ink-900">My services</a>
        <x-icon name="chevron-right" class="size-3.5" />
        <span class="font-medium text-ink-900">{{ $service->domain }}</span>
    </div>

    <x-page-header :title="$service->domain" :subtitle="$service->product?->name ?? 'Hosting service'">
        <x-slot:actions>
            <x-badge :color="$service->statusColor()">{{ $service->statusLabel() }}</x-badge>
            @if ($service->status === 'active')
                <button wire:click="requestCancellation" wire:confirm="Submit a cancellation request for this service?" class="wedo-btn-secondary">Request cancellation</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-panel title="Service overview">
                <dl class="grid gap-5 p-5 sm:grid-cols-2">
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Primary domain</dt><dd class="mt-1 text-sm font-semibold text-ink-900">{{ $service->domain }}</dd></div>
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Product</dt><dd class="mt-1 text-sm font-semibold text-ink-900">{{ $service->product?->name ?? 'Hosting' }}</dd></div>
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Billing cycle</dt><dd class="mt-1 text-sm font-semibold text-ink-900">{{ $service->cycleLabel() }}</dd></div>
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Recurring amount</dt><dd class="mt-1 text-sm font-semibold text-ink-900">{{ wedo_money((float) $service->amount, $currency) }}</dd></div>
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Next due date</dt><dd class="mt-1 text-sm font-semibold text-ink-900">{{ $service->next_due_date?->format('M j, Y') ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Server</dt><dd class="mt-1 text-sm font-semibold text-ink-900">{{ $service->server?->name ?? 'Pending assignment' }}</dd></div>
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Registered</dt><dd class="mt-1 text-sm font-semibold text-ink-900">{{ $service->registration_date?->format('M j, Y') ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-medium uppercase tracking-wide text-ink-400">WHM package</dt><dd class="mt-1 text-sm font-semibold text-ink-900">{{ $service->product?->whm_package ?? '—' }}</dd></div>
                </dl>
            </x-panel>

            <x-panel title="Billing history" subtitle="Invoices linked to this service">
                @if ($invoices->isEmpty())
                    <div class="p-5"><p class="text-sm text-ink-500">No invoices for this service yet.</p></div>
                @else
                    <div class="overflow-x-auto">
                        <table class="wedo-table">
                            <thead><tr><th>Invoice</th><th>Due</th><th>Status</th><th class="text-right">Total</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($invoices as $invoice)
                                    <tr>
                                        <td class="font-semibold text-ink-900">{{ $invoice->number }}</td>
                                        <td>{{ $invoice->due_date?->format('M j, Y') }}</td>
                                        <td><x-badge :color="$invoice->statusColor()">{{ $invoice->statusLabel() }}</x-badge></td>
                                        <td class="text-right font-semibold"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td>
                                        <td class="text-right"><a href="{{ route('portal.invoices.show', $invoice->id) }}" class="wedo-link text-xs">View</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-panel>
        </div>

        <div class="space-y-6">
            <x-panel title="cPanel credentials">
                <div class="space-y-4 p-5">
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-ink-400">Username</p>
                        <p class="mt-1 font-mono text-sm font-semibold text-ink-900">{{ $service->username ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-ink-400">Password</p>
                        <div class="mt-1 flex items-center justify-between gap-2">
                            <p class="font-mono text-sm font-semibold text-ink-900">{{ $showPassword ? ($service->password ?: 'Not set') : '••••••••••••' }}</p>
                            <button wire:click="$toggle('showPassword')" class="wedo-btn-ghost wedo-btn-sm">{{ $showPassword ? 'Hide' : 'Show' }}</button>
                        </div>
                    </div>
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-ink-400">Control panel</p>
                        <p class="mt-1 text-sm font-semibold text-ink-900">{{ $service->server?->hostname ? 'https://'.$service->server->hostname.':2083' : 'Pending' }}</p>
                    </div>
                    <p class="rounded-lg bg-amber-50 px-3 py-2 text-[11px] leading-relaxed text-amber-700">Keep your credentials private. Never share them over email or chat.</p>
                </div>
            </x-panel>

            <x-panel title="Need help?">
                <div class="p-5">
                    <p class="text-sm text-ink-500">Issues with this service? Open a support ticket and our team will help.</p>
                    <a href="{{ route('portal.support.index') }}" class="wedo-btn-dark mt-4 w-full justify-center"><x-icon name="lifebuoy" class="size-4" /> Contact support</a>
                </div>
            </x-panel>
        </div>
    </div>
</div>
