<?php

use App\Models\Order;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Orders')] class extends Component
{
    public string $search = '';

    public string $status = 'all';

    public function with(): array
    {
        $query = Order::query()->with(['client'])->withCount('items')->latest('placed_at');

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('number', 'like', '%'.$this->search.'%')
                    ->orWhereHas('client', fn ($c) => $c->where('email', 'like', '%'.$this->search.'%')
                        ->orWhere('first_name', 'like', '%'.$this->search.'%')
                        ->orWhere('last_name', 'like', '%'.$this->search.'%'));
            });
        }

        if ($this->status !== 'all') {
            $query->where('status', $this->status);
        }

        return [
            'orders' => $query->take(200)->get(),
            'counts' => [
                'all' => Order::count(),
                'pending' => Order::where('status', 'pending')->count(),
                'processing' => Order::where('status', 'processing')->count(),
                'active' => Order::where('status', 'active')->count(),
                'cancelled' => Order::where('status', 'cancelled')->count(),
            ],
            'revenue' => (float) Order::where('currency', wedo_default_currency())->where('status', 'active')->sum('total'),
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Orders" subtitle="Track checkout orders and their fulfilment status." eyebrow="Operations" />

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="All orders" :value="$counts['all']" icon="cart" hint="Lifetime" />
        <x-stat-card label="Pending" :value="$counts['pending']" icon="clock" hint="Awaiting payment" />
        <x-stat-card label="Processing" :value="$counts['processing']" icon="refresh" hint="Provisioning" />
        <x-stat-card label="Active revenue" :value="wedo_money($revenue)" icon="currency" hint="Completed orders" />
    </div>

    <x-panel>
        <div class="flex flex-col gap-3 border-b border-ink-100 p-4 sm:flex-row sm:items-center">
            <label class="relative w-full max-w-sm">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search order number or client…" class="wedo-input pl-9">
            </label>
            <select wire:model.live="status" class="wedo-select w-full sm:w-44">
                <option value="all">All statuses</option>
                <option value="pending">Pending</option>
                <option value="processing">Processing</option>
                <option value="active">Active</option>
                <option value="cancelled">Cancelled</option>
            </select>
        </div>

        @if ($orders->isEmpty())
            <div class="p-4"><x-empty-state icon="cart" title="No orders found" description="Orders placed from the store will appear here." /></div>
        @else
            <div class="overflow-x-auto">
                <table class="wedo-table">
                    <thead>
                        <tr><th>Order</th><th>Client</th><th>Items</th><th>Status</th><th>Payment</th><th>Placed</th><th class="text-right">Total</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td><a href="{{ route('admin.orders.show', $order->id) }}" class="text-sm font-semibold text-ink-900 hover:text-wedo-600">{{ $order->number }}</a></td>
                                <td>
                                    @if ($order->client)
                                        <a href="{{ route('admin.clients.show', $order->client_id) }}" class="text-sm text-ink-700 hover:text-wedo-600">{{ $order->client->displayName() }}</a>
                                    @else
                                        <span class="text-sm text-ink-400">Guest</span>
                                    @endif
                                </td>
                                <td><span class="wedo-badge border-ink-200 bg-ink-50 text-ink-600">{{ $order->items_count }}</span></td>
                                <td><x-badge :color="$order->statusColor()">{{ ucfirst($order->status) }}</x-badge></td>
                                <td><x-badge :color="$order->payment_status === 'paid' ? 'green' : 'amber'">{{ ucfirst($order->payment_status) }}</x-badge></td>
                                <td>{{ $order->placed_at?->format('M j, Y') ?? $order->created_at->format('M j, Y') }}</td>
                                <td class="text-right font-semibold"><x-money :amount="$order->total" :currency="$order->currency" /></td>
                                <td class="text-right"><a href="{{ route('admin.orders.show', $order->id) }}" class="wedo-link text-xs">View</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-panel>
</div>
