<?php

use App\Models\Client;
use App\Models\Payment;
use App\Services\AuditLogger;
use App\Services\Billing\PaymentService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Payments')] class extends Component
{
    public string $search = '';

    public string $status = 'all';

    public string $method = 'all';

    public function approve(int $id, PaymentService $payments): void
    {
        $payment = Payment::findOrFail($id);
        $payments->approve($payment);
        AuditLogger::record('payment.approved', $payment, 'Payment approved from payments list');
        session()->flash('success', 'Payment approved and invoice updated.');
    }

    public function decline(int $id, PaymentService $payments): void
    {
        $payment = Payment::findOrFail($id);
        $payments->decline($payment);
        AuditLogger::record('payment.declined', $payment, 'Payment declined from payments list');
        session()->flash('success', 'Payment declined.');
    }

    public function with(): array
    {
        $query = Payment::query()->with(['client', 'invoice', 'gateway'])->latest();

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('reference', 'like', '%'.$this->search.'%')
                    ->orWhere('transaction_id', 'like', '%'.$this->search.'%')
                    ->orWhereHas('client', fn ($c) => $c->where('email', 'like', '%'.$this->search.'%')
                        ->orWhere('first_name', 'like', '%'.$this->search.'%')
                        ->orWhere('last_name', 'like', '%'.$this->search.'%'));
            });
        }

        if ($this->status !== 'all') {
            $query->where('status', $this->status);
        }

        if ($this->method !== 'all') {
            $query->where('method', $this->method);
        }

        return [
            'payments' => $query->take(200)->get(),
            'counts' => [
                'approved' => (float) Payment::where('currency', wedo_default_currency())->where('status', 'approved')->sum('amount'),
                'pending' => Payment::where('status', 'pending')->count(),
                'declined' => Payment::whereIn('status', ['declined', 'failed'])->count(),
                'total' => Payment::where('status', 'approved')->count(),
            ],
            'methods' => Payment::query()->select('method')->distinct()->pluck('method'),
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Payments" subtitle="Verify manual payments and reconcile gateway transactions." eyebrow="Billing" />

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Collected" :value="wedo_money($counts['approved'])" icon="currency" hint="Approved payments" />
        <x-stat-card label="Awaiting review" :value="$counts['pending']" icon="clock" hint="Pending verification" />
        <x-stat-card label="Declined / failed" :value="$counts['declined']" icon="alert" hint="Rejected payments" />
        <x-stat-card label="Approved count" :value="$counts['total']" icon="check" hint="Lifetime" />
    </div>

    <x-panel>
        <div class="flex flex-col gap-3 border-b border-ink-100 p-4 lg:flex-row lg:items-center">
            <label class="relative w-full max-w-sm">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search reference or client…" class="wedo-input pl-9">
            </label>
            <select wire:model.live="status" class="wedo-select w-full lg:w-40">
                <option value="all">All statuses</option>
                <option value="pending">Pending</option>
                <option value="approved">Approved</option>
                <option value="declined">Declined</option>
                <option value="failed">Failed</option>
                <option value="refunded">Refunded</option>
            </select>
            <select wire:model.live="method" class="wedo-select w-full lg:w-44">
                <option value="all">All methods</option>
                @foreach ($methods as $m)
                    <option value="{{ $m }}">{{ ucfirst(str_replace('_', ' ', $m)) }}</option>
                @endforeach
            </select>
        </div>

        @if ($payments->isEmpty())
            <div class="p-4"><x-empty-state icon="credit-card" title="No payments found" description="Payments from clients will appear here for review." /></div>
        @else
            <div class="overflow-x-auto">
                <table class="wedo-table">
                    <thead>
                        <tr><th>Reference</th><th>Client</th><th>Invoice</th><th>Method</th><th>Date</th><th>Status</th><th class="text-right">Amount</th><th class="text-right">Actions</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($payments as $payment)
                            <tr>
                                <td class="font-mono text-xs font-semibold text-ink-900">{{ $payment->reference }}</td>
                                <td>
                                    <a href="{{ route('admin.clients.show', $payment->client_id) }}" class="text-sm text-ink-700 hover:text-wedo-600">{{ $payment->client?->displayName() }}</a>
                                </td>
                                <td>
                                    @if ($payment->invoice)
                                        <a href="{{ route('admin.invoices.show', $payment->invoice->id) }}" class="wedo-link text-xs">{{ $payment->invoice->number }}</a>
                                    @else
                                        <span class="text-xs text-ink-400">—</span>
                                    @endif
                                </td>
                                <td>{{ ucfirst(str_replace('_', ' ', $payment->method)) }}</td>
                                <td>{{ $payment->created_at->format('M j, Y') }}</td>
                                <td><x-badge :color="$payment->statusColor()">{{ ucfirst($payment->status) }}</x-badge></td>
                                <td class="text-right font-semibold"><x-money :amount="$payment->amount" :currency="$payment->currency" /></td>
                                <td class="text-right">
                                    <div class="flex justify-end gap-1">
                                        @if ($payment->proof_path)
                                            <a href="{{ route('admin.payments.proof', $payment->id) }}" target="_blank" class="rounded-lg p-1.5 text-ink-400 hover:bg-ink-100 hover:text-ink-700" title="View proof"><x-icon name="upload" class="size-4" /></a>
                                        @endif
                                        @if ($payment->status === 'pending')
                                            <button wire:click="approve({{ $payment->id }})" wire:confirm="Approve this payment?" class="rounded-lg p-1.5 text-emerald-600 hover:bg-emerald-50" title="Approve"><x-icon name="check" class="size-4" /></button>
                                            <button wire:click="decline({{ $payment->id }})" wire:confirm="Decline this payment?" class="rounded-lg p-1.5 text-red-600 hover:bg-red-50" title="Decline"><x-icon name="x" class="size-4" /></button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-panel>
</div>
