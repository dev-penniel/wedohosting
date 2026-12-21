<?php

use App\Models\Client;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Server;
use App\Models\Service;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Admin dashboard')] class extends Component
{
    public function with(): array
    {
        $monthStart = now()->startOfMonth();
        $currency = wedo_default_currency();

        $revenueThisMonth = (float) Payment::query()->where('currency', $currency)->where('status', 'approved')->where('paid_at', '>=', $monthStart)->sum('amount');
        $revenueLastMonth = (float) Payment::query()->where('currency', $currency)->where('status', 'approved')
            ->whereBetween('paid_at', [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()])->sum('amount');

        $outstanding = (float) Invoice::query()->where('currency', $currency)->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])->sum('total')
            - (float) Invoice::query()->where('currency', $currency)->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])->sum('amount_paid');

        $months = collect(range(5, 0))->map(fn ($i) => now()->subMonthsNoOverflow($i));

        $revenueSeries = $months->map(fn ($month) => [
            'label' => $month->format('M'),
            'value' => round((float) Payment::query()->where('currency', $currency)->where('status', 'approved')
                ->whereBetween('paid_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])->sum('amount'), 2),
        ]);

        $clientSeries = $months->map(fn ($month) => [
            'label' => $month->format('M'),
            'value' => Client::query()->whereBetween('created_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])->count(),
        ]);

        $statusCounts = [
            'active' => Service::query()->where('status', 'active')->count(),
            'suspended' => Service::query()->where('status', 'suspended')->count(),
            'pending' => Service::query()->where('status', 'pending')->count(),
            'terminated' => Service::query()->whereIn('status', ['terminated', 'cancelled'])->count(),
        ];

        return [
            'currency' => $currency,
            'stats' => [
                'revenue' => $revenueThisMonth,
                'revenue_trend' => $revenueLastMonth > 0 ? round((($revenueThisMonth - $revenueLastMonth) / $revenueLastMonth) * 100, 1) : null,
                'outstanding' => max(0, $outstanding),
                'clients' => Client::query()->where('status', 'active')->count(),
                'new_clients' => Client::query()->where('created_at', '>=', $monthStart)->count(),
                'services' => Service::query()->where('status', 'active')->count(),
                'domains' => Domain::query()->where('status', 'active')->count(),
                'orders' => Order::query()->whereIn('status', ['pending', 'processing'])->count(),
                'renewals' => Service::query()->where('status', 'active')->whereDate('next_due_date', '<=', now()->addDays(30))->count(),
            ],
            'revenueSeries' => $revenueSeries,
            'clientSeries' => $clientSeries,
            'statusCounts' => $statusCounts,
            'recentInvoices' => Invoice::query()->with('client')->latest('issue_date')->take(6)->get(),
            'recentOrders' => Order::query()->with('client')->latest()->take(5)->get(),
            'pendingPayments' => Payment::query()->with(['client', 'invoice'])->where('status', 'pending')->latest()->take(5)->get(),
            'expiringDomains' => Domain::query()->with('client')->where('status', 'active')
                ->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', now()->addDays(30))->orderBy('expiry_date')->take(5)->get(),
            'servers' => Server::query()->orderBy('name')->get(),
            'topProducts' => \App\Models\Product::query()->withCount('services')->orderByDesc('services_count')->take(4)->get(),
        ];
    }
}; ?>

<div class="space-y-6" x-data="{}">
    <x-page-header title="Dashboard" :subtitle="'Business overview for '.now()->format('F Y')" eyebrow="WEDO control centre">
        <x-slot:actions>
            <a href="{{ route('admin.invoices.index') }}" class="wedo-btn-secondary"><x-icon name="invoice" class="size-4" /> Create invoice</a>
            <a href="{{ route('admin.clients.index') }}" class="wedo-btn-primary"><x-icon name="plus" class="size-4" /> New client</a>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Revenue this month" :value="wedo_money($stats['revenue'], $currency)" icon="currency"
            :trend="$stats['revenue_trend'] !== null ? (($stats['revenue_trend'] >= 0 ? '+' : '').$stats['revenue_trend'].'%') : null"
            :trend-up="($stats['revenue_trend'] ?? 0) >= 0" hint="vs last month" />
        <x-stat-card label="Outstanding invoices" :value="wedo_money($stats['outstanding'], $currency)" icon="invoice" hint="Awaiting payment" />
        <x-stat-card label="Active clients" :value="$stats['clients']" icon="users" :trend="'+'.$stats['new_clients']" hint="new this month" />
        <x-stat-card label="Hosting accounts" :value="$stats['services']" icon="server" hint="Active services" />
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Domains" :value="$stats['domains']" icon="globe" hint="Registered & active" />
        <x-stat-card label="Open orders" :value="$stats['orders']" icon="cart" hint="Pending or processing" />
        <x-stat-card label="Renewals (30 days)" :value="$stats['renewals']" icon="calendar" hint="Services due soon" />
        <x-stat-card label="Servers online" :value="$servers->where('status', 'online')->count().'/'.$servers->count()" icon="database" hint="WHM nodes" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="wedo-card p-5 xl:col-span-2">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-semibold text-ink-900">Revenue performance</h2>
                    <p class="text-xs text-ink-500">Approved payments over the last six months</p>
                </div>
                <span class="wedo-badge border-emerald-200 bg-emerald-50 text-emerald-700">Live</span>
            </div>
            <div class="mt-5 h-72">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>

        <div class="wedo-card p-5">
            <h2 class="text-sm font-semibold text-ink-900">Service health</h2>
            <p class="text-xs text-ink-500">Distribution by status</p>
            <div class="mt-5 h-56">
                <canvas id="serviceChart"></canvas>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2 text-xs">
                @foreach ([['Active', 'active', 'bg-emerald-500'], ['Suspended', 'suspended', 'bg-amber-500'], ['Pending', 'pending', 'bg-sky-500'], ['Terminated', 'terminated', 'bg-ink-300']] as [$label, $key, $color])
                    <div class="flex items-center gap-2"><span class="size-2 rounded-full {{ $color }}"></span>{{ $label }} <span class="ml-auto font-semibold text-ink-800">{{ $statusCounts[$key] }}</span></div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <x-panel class="xl:col-span-2" title="Recent invoices" subtitle="Latest billing activity">
            <x-slot:actions>
                <a href="{{ route('admin.invoices.index') }}" class="wedo-btn-secondary wedo-btn-sm">All invoices</a>
            </x-slot:actions>
            <div class="overflow-x-auto">
                <table class="wedo-table">
                    <thead><tr><th>Invoice</th><th>Client</th><th>Status</th><th>Due</th><th class="text-right">Total</th></tr></thead>
                    <tbody>
                        @forelse ($recentInvoices as $invoice)
                            <tr>
                                <td><a href="{{ route('admin.invoices.show', $invoice->id) }}" class="font-semibold text-ink-900 hover:text-wedo-600">{{ $invoice->number }}</a></td>
                                <td>{{ $invoice->client->displayName() }}</td>
                                <td><x-badge :color="$invoice->statusColor()">{{ $invoice->statusLabel() }}</x-badge></td>
                                <td>{{ $invoice->due_date?->format('M j') }}</td>
                                <td class="text-right font-semibold"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-10 text-center text-ink-400">No invoices yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-panel>

        <div class="space-y-6">
            <x-panel title="Pending verifications" subtitle="Manual payments to review">
                @if ($pendingPayments->isEmpty())
                    <div class="px-5 py-8 text-center text-sm text-ink-400">Nothing pending. 🎉</div>
                @else
                    <div class="divide-y divide-ink-100">
                        @foreach ($pendingPayments as $payment)
                            <a href="{{ route('admin.payments.index') }}" class="flex items-center justify-between px-5 py-3.5 hover:bg-wedo-50/30">
                                <div>
                                    <p class="text-sm font-semibold text-ink-900">{{ $payment->client->displayName() }}</p>
                                    <p class="text-xs text-ink-500">{{ $payment->reference }} · {{ $payment->created_at->diffForHumans() }}</p>
                                </div>
                                <span class="text-sm font-semibold"><x-money :amount="$payment->amount" :currency="$payment->currency" /></span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </x-panel>

            <x-panel title="Domain renewals" subtitle="Expiring in 30 days">
                @if ($expiringDomains->isEmpty())
                    <div class="px-5 py-8 text-center text-sm text-ink-400">No domains expiring soon.</div>
                @else
                    <div class="divide-y divide-ink-100">
                        @foreach ($expiringDomains as $domain)
                            <div class="flex items-center justify-between px-5 py-3.5">
                                <div>
                                    <p class="text-sm font-semibold text-ink-900">{{ $domain->domain }}</p>
                                    <p class="text-xs text-ink-500">{{ $domain->client->displayName() }}</p>
                                </div>
                                <span class="text-xs font-medium text-amber-600">{{ $domain->expiry_date?->format('M j, Y') }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-panel>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-panel title="Recent orders">
            <div class="divide-y divide-ink-100">
                @forelse ($recentOrders as $order)
                    <a href="{{ route('admin.orders.show', $order->id) }}" class="flex items-center justify-between px-5 py-3.5 hover:bg-wedo-50/30">
                        <div>
                            <p class="text-sm font-semibold text-ink-900">{{ $order->number }}</p>
                            <p class="text-xs text-ink-500">{{ $order->client?->displayName() ?? 'Guest' }} · {{ $order->created_at->format('M j, Y') }}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            <x-badge :color="$order->statusColor()">{{ ucfirst($order->status) }}</x-badge>
                            <span class="text-sm font-semibold"><x-money :amount="$order->total" :currency="$order->currency" /></span>
                        </div>
                    </a>
                @empty
                    <div class="px-5 py-8 text-center text-sm text-ink-400">No orders yet.</div>
                @endforelse
            </div>
        </x-panel>

        <x-panel title="Top products" subtitle="By active services">
            <div class="divide-y divide-ink-100">
                @forelse ($topProducts as $product)
                    <div class="flex items-center justify-between px-5 py-3.5">
                        <div>
                            <p class="text-sm font-semibold text-ink-900">{{ $product->name }}</p>
                            <p class="text-xs text-ink-500">{{ $product->typeLabel() }}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm font-semibold">{{ wedo_money((float) $product->price) }}</p>
                            <p class="text-xs text-ink-500">{{ $product->services_count }} services</p>
                        </div>
                    </div>
                @empty
                    <div class="px-5 py-8 text-center text-sm text-ink-400">No products yet.</div>
                @endforelse
            </div>
        </x-panel>
    </div>
</div>

@script
<script>
    let charts = {};

    function buildCharts() {
        if (! window.Chart) { setTimeout(buildCharts, 60); return; }

        const revenueCanvas = document.getElementById('revenueChart');
        const serviceCanvas = document.getElementById('serviceChart');
        if (! revenueCanvas) return;

        const currencySymbol = @js(wedo_currency_symbol($currency));

        Object.values(charts).forEach((chart) => chart && chart.destroy());
        charts = {};

        charts.revenue = new Chart(revenueCanvas, {
            type: 'bar',
            data: {
                labels: @js($revenueSeries->pluck('label')),
                datasets: [{
                    label: 'Revenue',
                    data: @js($revenueSeries->pluck('value')),
                    backgroundColor: '#ff6a00',
                    borderRadius: 8,
                    maxBarThickness: 38,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { display: false }, ticks: { color: '#90909e' } },
                    y: { beginAtZero: true, grid: { color: '#f0f0f2' }, ticks: { color: '#90909e', callback: (v) => currencySymbol + Number(v).toLocaleString() } },
                },
            },
        });

        charts.services = new Chart(serviceCanvas, {
            type: 'doughnut',
            data: {
                labels: ['Active', 'Suspended', 'Pending', 'Terminated'],
                datasets: [{
                    data: @js(array_values($statusCounts)),
                    backgroundColor: ['#10b981', '#f59e0b', '#0ea5e9', '#d9d9df'],
                    borderWidth: 0,
                    hoverOffset: 6,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '68%',
                plugins: { legend: { display: false } },
            },
        });
    }

    buildCharts();
    document.addEventListener('livewire:navigated', buildCharts);
</script>
@endscript
