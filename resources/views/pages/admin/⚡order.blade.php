<?php

use App\Models\Order;
use App\Services\AuditLogger;
use App\Services\Billing\OrderService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Order details')] class extends Component
{
    public int $orderId;

    public function mount(int $id): void
    {
        $this->orderId = Order::findOrFail($id)->id;
    }

    public function order(): Order
    {
        return Order::with(['client', 'items.product', 'invoices.payments', 'services.product'])->findOrFail($this->orderId);
    }

    public function finalize(OrderService $orders): void
    {
        $order = $this->order();

        if ($order->status === Order::STATUS_CANCELLED) {
            session()->flash('error', 'A cancelled order cannot be fulfilled.');

            return;
        }

        $orders->finalize($order);
        AuditLogger::record('order.finalized', $order, 'Order finalized manually');
        session()->flash('success', 'Order finalized. Services and domains have been created and provisioning queued.');
    }

    public function cancel(): void
    {
        $order = $this->order();

        if ($order->status === Order::STATUS_ACTIVE) {
            session()->flash('error', 'Active orders cannot be cancelled.');

            return;
        }

        $order->update(['status' => Order::STATUS_CANCELLED]);
        AuditLogger::record('order.cancelled', $order, 'Order cancelled');
        session()->flash('success', 'Order cancelled.');
    }

    public function with(): array
    {
        $order = $this->order();

        return [
            'order' => $order,
            'invoice' => $order->invoices()->first(),
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex items-center gap-2 text-sm text-ink-500">
        <a href="{{ route('admin.orders.index') }}" class="hover:text-ink-900">Orders</a>
        <x-icon name="chevron-right" class="size-3.5" />
        <span class="font-medium text-ink-900">{{ $order->number }}</span>
    </div>

    <x-page-header :title="$order->number" :subtitle="'Placed '.($order->placed_at ?? $order->created_at)->format('M j, Y g:ia').' · '.$order->client?->displayName()">
        <x-slot:actions>
            <x-badge :color="$order->statusColor()">{{ ucfirst($order->status) }}</x-badge>
            @if (! in_array($order->status, ['active', 'cancelled'], true))
                <button wire:click="finalize" wire:confirm="Fulfil this order now?" class="wedo-btn-primary">Fulfil order</button>
                <button wire:click="cancel" wire:confirm="Cancel this order?" class="wedo-btn-secondary">Cancel</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif
    @if (session('error')) <x-alert type="error">{{ session('error') }}</x-alert> @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-panel title="Order items">
                <div class="overflow-x-auto">
                    <table class="wedo-table">
                        <thead><tr><th>Description</th><th>Cycle</th><th class="text-right">Qty</th><th class="text-right">Unit</th><th class="text-right">Total</th></tr></thead>
                        <tbody>
                            @foreach ($order->items as $item)
                                <tr>
                                    <td>
                                        <p class="font-medium text-ink-900">{{ $item->description }}</p>
                                        @if ($item->domain)<p class="text-xs text-ink-400">{{ $item->domain }}</p>@endif
                                    </td>
                                    <td>{{ $item->billing_cycle ? \App\Models\BillingCycle::label($item->billing_cycle) : '—' }}</td>
                                    <td class="text-right">{{ $item->quantity }}</td>
                                    <td class="text-right"><x-money :amount="$item->unit_price" :currency="$order->currency" /></td>
                                    <td class="text-right font-semibold"><x-money :amount="$item->total" :currency="$order->currency" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="ml-auto w-full max-w-xs space-y-2 border-t border-ink-100 px-5 py-4 text-sm">
                    <div class="flex justify-between text-ink-500"><span>Subtotal</span><span><x-money :amount="$order->subtotal" :currency="$order->currency" /></span></div>
                    <div class="flex justify-between text-ink-500"><span>Tax</span><span><x-money :amount="$order->tax" :currency="$order->currency" /></span></div>
                    <div class="flex justify-between border-t border-ink-100 pt-2 font-bold text-ink-900"><span>Total</span><span><x-money :amount="$order->total" :currency="$order->currency" /></span></div>
                </div>
            </x-panel>

            <x-panel title="Provisioned services">
                @if ($order->services->isEmpty())
                    <p class="px-5 py-8 text-center text-sm text-ink-400">No services created yet. Fulfil the order to provision.</p>
                @else
                    <div class="divide-y divide-ink-100">
                        @foreach ($order->services as $service)
                            <div class="flex items-center justify-between px-5 py-3.5">
                                <div>
                                    <a href="{{ route('admin.services.show', $service->id) }}" class="text-sm font-semibold text-ink-900 hover:text-wedo-600">{{ $service->domain }}</a>
                                    <p class="text-xs text-ink-500">{{ $service->product?->name ?? 'Hosting' }}</p>
                                </div>
                                <x-badge :color="$service->statusColor()">{{ $service->statusLabel() }}</x-badge>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-panel>
        </div>

        <div class="space-y-6">
            <x-panel title="Client">
                @if ($order->client)
                    <div class="space-y-2 p-5 text-sm">
                        <p class="font-semibold text-ink-900">{{ $order->client->displayName() }}</p>
                        <p class="text-ink-500">{{ $order->client->email }}</p>
                        <a href="{{ route('admin.clients.show', $order->client->id) }}" class="wedo-btn-secondary mt-2 w-full justify-center">View client</a>
                    </div>
                @else
                    <p class="px-5 py-8 text-center text-sm text-ink-400">Guest checkout.</p>
                @endif
            </x-panel>

            <x-panel title="Invoice">
                @if ($invoice)
                    <div class="space-y-2 p-5 text-sm">
                        <a href="{{ route('admin.invoices.show', $invoice->id) }}" class="font-semibold text-ink-900 hover:text-wedo-600">{{ $invoice->number }}</a>
                        <p class="text-xs text-ink-500">Due {{ $invoice->due_date?->format('M j, Y') }}</p>
                        <x-badge :color="$invoice->statusColor()">{{ $invoice->statusLabel() }}</x-badge>
                        <p class="pt-2 text-lg font-bold text-ink-900"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></p>
                    </div>
                @else
                    <p class="px-5 py-8 text-center text-sm text-ink-400">No invoice linked.</p>
                @endif
            </x-panel>

            <x-panel title="Order notes">
                <p class="whitespace-pre-line p-5 text-sm text-ink-600">{{ $order->notes ?: 'No notes.' }}</p>
            </x-panel>
        </div>
    </div>
</div>
