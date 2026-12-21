<?php

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Service;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Reports')] class extends Component
{
    public string $range = '12';

    public function with(): array
    {
        $months = (int) $this->range;
        $currency = wedo_default_currency();
        $periods = collect(range($months - 1, 0))->map(fn ($i) => now()->startOfMonth()->subMonthsNoOverflow($i));

        $revenueSeries = $periods->map(fn ($month) => [
            'label' => $month->format('M y'),
            'value' => round((float) Payment::query()->where('currency', $currency)->where('status', 'approved')
                ->whereBetween('paid_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])->sum('amount'), 2),
        ]);

        $clientSeries = $periods->map(fn ($month) => [
            'label' => $month->format('M y'),
            'value' => Client::query()->whereBetween('created_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])->count(),
        ]);

        $methodBreakdown = Payment::query()
            ->select('method', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as count'))
            ->where('currency', $currency)
            ->where('status', 'approved')
            ->groupBy('method')
            ->orderByDesc('total')
            ->get();

        $taxCollected = (float) Invoice::query()->where('currency', $currency)->where('status', 'paid')->sum('tax_total');
        $revenueTotal = (float) Payment::query()->where('currency', $currency)->where('status', 'approved')->sum('amount');
        $avgInvoice = (float) Invoice::query()->where('currency', $currency)->avg('total');

        $aging = [
            'current' => Invoice::where('currency', $currency)->whereIn('status', ['unpaid', 'partially_paid'])->whereDate('due_date', '>=', now())->sum('total'),
            '1_30' => Invoice::where('currency', $currency)->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])->whereDate('due_date', '<', now())->whereDate('due_date', '>=', now()->subDays(30))->sum('total'),
            '31_60' => Invoice::where('currency', $currency)->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])->whereDate('due_date', '<', now()->subDays(30))->whereDate('due_date', '>=', now()->subDays(60))->sum('total'),
            '60_plus' => Invoice::where('currency', $currency)->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])->whereDate('due_date', '<', now()->subDays(60))->sum('total'),
        ];

        return [
            'currency' => $currency,
            'revenueSeries' => $revenueSeries,
            'clientSeries' => $clientSeries,
            'methodBreakdown' => $methodBreakdown,
            'stats' => [
                'revenue' => $revenueTotal,
                'this_month' => (float) Payment::where('currency', $currency)->where('status', 'approved')->where('paid_at', '>=', now()->startOfMonth())->sum('amount'),
                'tax' => $taxCollected,
                'avg_invoice' => $avgInvoice,
                'active_services' => Service::where('status', 'active')->count(),
                'clients' => Client::count(),
            ],
            'aging' => $aging,
            'agingTotal' => array_sum($aging),
            'topProducts' => Product::query()->withCount(['services' => fn ($q) => $q->where('status', 'active')])
                ->orderByDesc('services_count')->take(6)->get(),
            'mrr' => (float) Service::where('status', 'active')->whereHas('client', fn ($q) => $q->where('currency', $currency))->get()->sum(fn (Service $s) => match ($s->billing_cycle) {
                'monthly' => (float) $s->amount,
                'quarterly' => (float) $s->amount / 3,
                'semi_annually' => (float) $s->amount / 6,
                'annually' => (float) $s->amount / 12,
                'biennially' => (float) $s->amount / 24,
                'triennially' => (float) $s->amount / 36,
                default => (float) $s->amount,
            }),
        ];
    }
}; ?>

<div class="space-y-6" wire:key="reports-{{ $range }}">
    <x-page-header title="Reports" subtitle="Revenue, growth and receivables at a glance." eyebrow="Insights">
        <x-slot:actions>
            <select wire:model.live="range" class="wedo-select w-36">
                <option value="6">Last 6 months</option>
                <option value="12">Last 12 months</option>
                <option value="24">Last 24 months</option>
            </select>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Revenue this month" :value="wedo_money($stats['this_month'])" icon="currency" hint="Approved payments" />
        <x-stat-card label="Estimated MRR" :value="wedo_money($mrr)" icon="chart" hint="Normalised recurring revenue" />
        <x-stat-card label="Tax collected" :value="wedo_money($stats['tax'])" icon="invoice" hint="On paid invoices" />
        <x-stat-card label="Avg invoice" :value="wedo_money($stats['avg_invoice'])" icon="invoice" hint="All invoices" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="wedo-card p-5 xl:col-span-2">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-semibold text-ink-900">Revenue trend</h2>
                    <p class="text-xs text-ink-500">Approved payments per month</p>
                </div>
                <span class="wedo-badge border-wedo-200 bg-wedo-50 text-wedo-700">{{ wedo_money($stats['revenue']) }} total</span>
            </div>
            <div class="mt-5 h-72"><canvas id="reportRevenue"></canvas></div>
        </div>

        <div class="wedo-card p-5">
            <h2 class="text-sm font-semibold text-ink-900">Payments by method</h2>
            <p class="text-xs text-ink-500">Approved value split</p>
            <div class="mt-5 h-56"><canvas id="reportMethods"></canvas></div>
            <div class="mt-4 space-y-1.5 text-xs">
                @forelse ($methodBreakdown as $row)
                    <div class="flex items-center justify-between">
                        <span class="text-ink-500">{{ ucfirst(str_replace('_', ' ', $row->method)) }}</span>
                        <span class="font-semibold text-ink-800">{{ wedo_money((float) $row->total) }}</span>
                    </div>
                @empty
                    <p class="text-ink-400">No approved payments yet.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="wedo-card p-5 xl:col-span-2">
            <h2 class="text-sm font-semibold text-ink-900">New clients</h2>
            <p class="text-xs text-ink-500">Sign-ups per month</p>
            <div class="mt-5 h-64"><canvas id="reportClients"></canvas></div>
        </div>

        <x-panel title="Receivables aging" subtitle="Outstanding invoice balances">
            <div class="space-y-4 p-5">
                @foreach ([['Current', 'current', 'bg-emerald-500'], ['1–30 days', '1_30', 'bg-amber-500'], ['31–60 days', '31_60', 'bg-orange-500'], ['60+ days', '60_plus', 'bg-red-500']] as [$label, $key, $color])
                    @php $pct = $agingTotal > 0 ? round(($aging[$key] / $agingTotal) * 100) : 0; @endphp
                    <div>
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-medium text-ink-700">{{ $label }}</span>
                            <span class="font-semibold text-ink-900">{{ wedo_money((float) $aging[$key]) }}</span>
                        </div>
                        <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-ink-100">
                            <div class="h-full rounded-full {{ $color }}" style="width: {{ $pct }}%"></div>
                        </div>
                    </div>
                @endforeach
                <div class="flex justify-between border-t border-ink-100 pt-3 text-sm">
                    <span class="text-ink-500">Total outstanding</span>
                    <span class="font-bold text-ink-900">{{ wedo_money($agingTotal) }}</span>
                </div>
            </div>
        </x-panel>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-panel title="Top products" subtitle="By active services">
            <div class="divide-y divide-ink-100">
                @forelse ($topProducts as $product)
                    <div class="flex items-center justify-between px-5 py-3.5">
                        <div>
                            <p class="text-sm font-semibold text-ink-900">{{ $product->name }}</p>
                            <p class="text-xs text-ink-500">{{ $product->typeLabel() }}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm font-semibold text-ink-900">{{ $product->services_count }} active</p>
                            <p class="text-xs text-ink-500">{{ wedo_money((float) $product->price) }} base</p>
                        </div>
                    </div>
                @empty
                    <p class="px-5 py-8 text-center text-sm text-ink-400">No products yet.</p>
                @endforelse
            </div>
        </x-panel>

        <x-panel title="Business summary">
            <div class="grid grid-cols-2 gap-4 p-5">
                <div class="rounded-xl bg-ink-50 p-4">
                    <p class="text-xs uppercase tracking-wide text-ink-400">Total revenue</p>
                    <p class="mt-1 text-xl font-bold text-ink-900">{{ wedo_money($stats['revenue']) }}</p>
                </div>
                <div class="rounded-xl bg-ink-50 p-4">
                    <p class="text-xs uppercase tracking-wide text-ink-400">Active services</p>
                    <p class="mt-1 text-xl font-bold text-ink-900">{{ $stats['active_services'] }}</p>
                </div>
                <div class="rounded-xl bg-ink-50 p-4">
                    <p class="text-xs uppercase tracking-wide text-ink-400">Total clients</p>
                    <p class="mt-1 text-xl font-bold text-ink-900">{{ $stats['clients'] }}</p>
                </div>
                <div class="rounded-xl bg-ink-50 p-4">
                    <p class="text-xs uppercase tracking-wide text-ink-400">Tax collected</p>
                    <p class="mt-1 text-xl font-bold text-ink-900">{{ wedo_money($stats['tax']) }}</p>
                </div>
            </div>
        </x-panel>
    </div>
</div>

@script
<script>
    let reportCharts = {};

    function buildReportCharts() {
        if (! window.Chart) { setTimeout(buildReportCharts, 60); return; }
        if (! document.getElementById('reportRevenue')) return;

        Object.values(reportCharts).forEach((c) => c && c.destroy());
        reportCharts = {};

        const currencySymbol = @js(wedo_currency_symbol($currency));
        const months = @js($revenueSeries->pluck('label'));
        const revenue = @js($revenueSeries->pluck('value'));
        const clients = @js($clientSeries->pluck('value'));
        const methods = @js($methodBreakdown->pluck('method')->map(fn ($m) => ucfirst(str_replace('_', ' ', $m))));
        const methodTotals = @js($methodBreakdown->pluck('total')->map(fn ($v) => (float) $v));

        reportCharts.revenue = new Chart(document.getElementById('reportRevenue'), {
            type: 'line',
            data: {
                labels: months,
                datasets: [{
                    label: 'Revenue',
                    data: revenue,
                    borderColor: '#ff6a00',
                    backgroundColor: 'rgba(255,106,0,0.12)',
                    fill: true,
                    tension: 0.35,
                    pointBackgroundColor: '#ff6a00',
                    pointRadius: 3,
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

        reportCharts.clients = new Chart(document.getElementById('reportClients'), {
            type: 'bar',
            data: {
                labels: months,
                datasets: [{ label: 'New clients', data: clients, backgroundColor: '#17171b', borderRadius: 6, maxBarThickness: 26 }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { display: false }, ticks: { color: '#90909e' } },
                    y: { beginAtZero: true, grid: { color: '#f0f0f2' }, ticks: { color: '#90909e', precision: 0 } },
                },
            },
        });

        reportCharts.methods = new Chart(document.getElementById('reportMethods'), {
            type: 'doughnut',
            data: {
                labels: methods.length ? methods : ['No data'],
                datasets: [{
                    data: methodTotals.length ? methodTotals : [1],
                    backgroundColor: ['#ff6a00', '#17171b', '#10b981', '#0ea5e9', '#f59e0b', '#d9d9df'],
                    borderWidth: 0,
                }],
            },
            options: { responsive: true, maintainAspectRatio: false, cutout: '68%', plugins: { legend: { display: false } } },
        });
    }

    buildReportCharts();
    document.addEventListener('livewire:navigated', buildReportCharts);
</script>
@endscript
