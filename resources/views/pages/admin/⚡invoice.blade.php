<?php

use App\Jobs\SendTemplateEmailJob;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\Billing\PaymentService;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Invoice details')] class extends Component
{
    public int $invoiceId;

    public bool $paymentModal = false;

    public string $paymentAmount = '';

    public string $paymentMethod = 'bank_transfer';

    public string $paymentReference = '';

    public string $paymentNotes = '';

    public function mount(int $id): void
    {
        $this->invoiceId = Invoice::findOrFail($id)->id;
        $this->paymentAmount = (string) $this->invoice()->balance();
    }

    public function invoice(): Invoice
    {
        return Invoice::with(['client', 'items', 'payments.gateway', 'payments.verifier', 'order'])->findOrFail($this->invoiceId);
    }

    public function recordPayment(PaymentService $payments): void
    {
        $invoice = $this->invoice();

        $this->validate([
            'paymentAmount' => 'required|numeric|min:0.01',
            'paymentMethod' => 'required|in:bank_transfer,cash,card,paypal,paystack,stripe,other',
            'paymentReference' => 'required|string|max:120',
        ]);

        $payment = Payment::create([
            'client_id' => $invoice->client_id,
            'invoice_id' => $invoice->id,
            'reference' => $this->paymentReference,
            'method' => $this->paymentMethod,
            'amount' => $this->paymentAmount,
            'currency' => $invoice->currency,
            'status' => Payment::STATUS_PENDING,
            'paid_at' => now(),
            'notes' => $this->paymentNotes ?: null,
            'verified_by' => auth()->id(),
            'verified_at' => now(),
        ]);

        $payments->approve($payment);

        AuditLogger::record('payment.recorded', $payment, 'Manual payment recorded on '.$invoice->number);
        $this->paymentModal = false;
        $this->reset(['paymentReference', 'paymentNotes']);
        $this->paymentAmount = (string) $this->invoice()->balance();
        session()->flash('success', 'Payment recorded and invoice updated.');
    }

    public function approvePayment(int $paymentId, PaymentService $payments): void
    {
        $payment = Payment::where('invoice_id', $this->invoiceId)->findOrFail($paymentId);
        $payments->approve($payment);
        AuditLogger::record('payment.approved', $payment, 'Payment approved');
        session()->flash('success', 'Payment approved.');
    }

    public function declinePayment(int $paymentId, PaymentService $payments): void
    {
        $payment = Payment::where('invoice_id', $this->invoiceId)->findOrFail($paymentId);
        $payments->decline($payment);
        AuditLogger::record('payment.declined', $payment, 'Payment declined');
        session()->flash('success', 'Payment declined.');
    }

    public function sendInvoice(): void
    {
        $invoice = $this->invoice();

        SendTemplateEmailJob::dispatch('invoice_created', $invoice->client->email, [
            'client_name' => $invoice->client->fullName(),
            'invoice_number' => $invoice->number,
            'invoice_total' => wedo_money((float) $invoice->total, $invoice->currency),
            'due_date' => $invoice->due_date?->format('M j, Y'),
            'company_name' => Setting::get('company_name', 'WEDO Hosting'),
        ]);

        AuditLogger::record('invoice.emailed', $invoice, 'Invoice emailed to client');
        session()->flash('success', 'Invoice email queued.');
    }

    public function cancel(): void
    {
        $invoice = $this->invoice();

        if ((float) $invoice->amount_paid > 0) {
            session()->flash('error', 'Invoices with payments cannot be cancelled.');

            return;
        }

        $invoice->update(['status' => Invoice::STATUS_CANCELLED]);
        AuditLogger::record('invoice.cancelled', $invoice, 'Invoice cancelled');
        session()->flash('success', 'Invoice cancelled.');
    }

    public function with(): array
    {
        $invoice = $this->invoice();

        return [
            'invoice' => $invoice,
            'company' => Setting::get('company_name', 'WEDO Hosting'),
            'bank' => [
                'name' => Setting::get('bank_name', ''),
                'account_name' => Setting::get('bank_account_name', ''),
                'account_number' => Setting::get('bank_account_number', ''),
            ],
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex items-center gap-2 text-sm text-ink-500">
        <a href="{{ route('admin.invoices.index') }}" class="hover:text-ink-900">Invoices</a>
        <x-icon name="chevron-right" class="size-3.5" />
        <span class="font-medium text-ink-900">{{ $invoice->number }}</span>
    </div>

    <x-page-header :title="'Invoice '.$invoice->number" :subtitle="'Issued '.$invoice->issue_date?->format('M j, Y').' · Due '.$invoice->due_date?->format('M j, Y')">
        <x-slot:actions>
            <x-badge :color="$invoice->statusColor()">{{ $invoice->statusLabel() }}</x-badge>
            <button wire:click="sendInvoice" class="wedo-btn-secondary"><x-icon name="mail" class="size-4" /> Email</button>
            @if (! $invoice->isPaid())
                <button wire:click="$set('paymentModal', true)" class="wedo-btn-primary"><x-icon name="plus" class="size-4" /> Record payment</button>
            @endif
            @if (! $invoice->isPaid() && (float) $invoice->amount_paid <= 0 && $invoice->status !== 'cancelled')
                <button wire:click="cancel" wire:confirm="Cancel this invoice?" class="wedo-btn-ghost text-red-600">Cancel</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif
    @if (session('error')) <x-alert type="error">{{ session('error') }}</x-alert> @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-panel title="Invoice items">
                <div class="overflow-x-auto">
                    <table class="wedo-table">
                        <thead><tr><th>Description</th><th class="text-right">Qty</th><th class="text-right">Unit price</th><th class="text-right">Total</th></tr></thead>
                        <tbody>
                            @foreach ($invoice->items as $item)
                                <tr>
                                    <td class="font-medium text-ink-900">{{ $item->description }}</td>
                                    <td class="text-right">{{ rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') }}</td>
                                    <td class="text-right"><x-money :amount="$item->unit_price" :currency="$invoice->currency" /></td>
                                    <td class="text-right font-semibold"><x-money :amount="$item->total" :currency="$invoice->currency" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="ml-auto w-full max-w-xs space-y-2 border-t border-ink-100 px-5 py-4 text-sm">
                    <div class="flex justify-between text-ink-500"><span>Subtotal</span><span><x-money :amount="$invoice->subtotal" :currency="$invoice->currency" /></span></div>
                    @if ((float) $invoice->discount > 0)
                        <div class="flex justify-between text-ink-500"><span>Discount</span><span>-<x-money :amount="$invoice->discount" :currency="$invoice->currency" /></span></div>
                    @endif
                    <div class="flex justify-between text-ink-500"><span>Tax ({{ (float) $invoice->tax_rate }}%)</span><span><x-money :amount="$invoice->tax_total" :currency="$invoice->currency" /></span></div>
                    <div class="flex justify-between border-t border-ink-100 pt-2 font-bold text-ink-900"><span>Total</span><span><x-money :amount="$invoice->total" :currency="$invoice->currency" /></span></div>
                    <div class="flex justify-between text-ink-500"><span>Paid</span><span><x-money :amount="$invoice->amount_paid" :currency="$invoice->currency" /></span></div>
                    <div class="flex justify-between text-base font-bold text-wedo-600"><span>Balance</span><span><x-money :amount="$invoice->balance()" :currency="$invoice->currency" /></span></div>
                </div>
            </x-panel>

            <x-panel title="Payments" subtitle="All payments recorded against this invoice">
                @if ($invoice->payments->isEmpty())
                    <p class="px-5 py-8 text-center text-sm text-ink-400">No payments recorded yet.</p>
                @else
                    <div class="divide-y divide-ink-100">
                        @foreach ($invoice->payments as $payment)
                            <div class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p class="text-sm font-semibold text-ink-900">{{ ucfirst(str_replace('_', ' ', $payment->method)) }} · {{ $payment->reference }}</p>
                                    <p class="text-xs text-ink-500">{{ $payment->created_at->format('M j, Y g:ia') }}@if ($payment->verifier) · verified by {{ $payment->verifier->name }}@endif</p>
                                    @if ($payment->notes)<p class="mt-1 text-xs text-ink-400">{{ $payment->notes }}</p>@endif
                                </div>
                                <div class="flex items-center gap-3">
                                    @if ($payment->proof_path)
                                        <a href="{{ route('admin.payments.proof', $payment->id) }}" target="_blank" class="wedo-btn-secondary wedo-btn-sm">Proof</a>
                                    @endif
                                    <div class="text-right">
                                        <p class="text-sm font-semibold"><x-money :amount="$payment->amount" :currency="$payment->currency" /></p>
                                        <x-badge :color="$payment->statusColor()">{{ ucfirst($payment->status) }}</x-badge>
                                    </div>
                                    @if ($payment->status === 'pending')
                                        <div class="flex gap-1">
                                            <button wire:click="approvePayment({{ $payment->id }})" class="rounded-lg p-1.5 text-emerald-600 hover:bg-emerald-50" title="Approve"><x-icon name="check" class="size-4" /></button>
                                            <button wire:click="declinePayment({{ $payment->id }})" wire:confirm="Decline this payment?" class="rounded-lg p-1.5 text-red-600 hover:bg-red-50" title="Decline"><x-icon name="x" class="size-4" /></button>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-panel>
        </div>

        <div class="space-y-6">
            <x-panel title="Client">
                <div class="space-y-2 p-5 text-sm">
                    <p class="font-semibold text-ink-900">{{ $invoice->client?->displayName() }}</p>
                    <p class="text-ink-500">{{ $invoice->client?->email }}</p>
                    <a href="{{ route('admin.clients.show', $invoice->client_id) }}" class="wedo-btn-secondary mt-2 w-full justify-center">View client</a>
                </div>
            </x-panel>

            <x-panel title="Details">
                <div class="space-y-3 p-5 text-sm">
                    <div class="flex justify-between"><span class="text-ink-500">Currency</span><span class="font-medium">{{ $invoice->currency }}</span></div>
                    <div class="flex justify-between"><span class="text-ink-500">Order</span>
                        <span class="font-medium">
                            @if ($invoice->order)<a href="{{ route('admin.orders.show', $invoice->order->id) }}" class="hover:text-wedo-600">{{ $invoice->order->number }}</a>@else — @endif
                        </span>
                    </div>
                    <div class="flex justify-between"><span class="text-ink-500">Paid date</span><span class="font-medium">{{ $invoice->paid_date?->format('M j, Y') ?? '—' }}</span></div>
                    <div class="flex justify-between"><span class="text-ink-500">Company</span><span class="font-medium">{{ $company }}</span></div>
                </div>
            </x-panel>

            @if ($invoice->notes)
                <x-panel title="Notes">
                    <p class="whitespace-pre-line p-5 text-sm text-ink-600">{{ $invoice->notes }}</p>
                </x-panel>
            @endif

            @if ($bank['name'] || $bank['account_number'])
                <x-panel title="Bank transfer details">
                    <div class="space-y-1 p-5 text-sm text-ink-600">
                        <p><span class="text-ink-400">Bank:</span> {{ $bank['name'] }}</p>
                        <p><span class="text-ink-400">Account:</span> {{ $bank['account_name'] }}</p>
                        <p><span class="text-ink-400">Number:</span> {{ $bank['account_number'] }}</p>
                    </div>
                </x-panel>
            @endif
        </div>
    </div>

    @if ($paymentModal)
        <x-modal title="Record payment" :open="true">
            <form wire:submit="recordPayment" class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="wedo-label">Amount</label>
                        <input wire:model="paymentAmount" type="number" step="0.01" min="0.01" class="wedo-input">
                        @error('paymentAmount') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Method</label>
                        <select wire:model="paymentMethod" class="wedo-select">
                            <option value="bank_transfer">Bank transfer</option>
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="paypal">PayPal</option>
                            <option value="paystack">Paystack</option>
                            <option value="stripe">Stripe</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Reference</label>
                        <input wire:model="paymentReference" type="text" class="wedo-input" placeholder="Transaction ID or receipt number">
                        @error('paymentReference') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Notes</label>
                        <textarea wire:model="paymentNotes" rows="2" class="wedo-input"></textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('paymentModal', false)" class="wedo-btn-secondary">Cancel</button>
                    <button type="submit" class="wedo-btn-primary">Record &amp; approve</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
