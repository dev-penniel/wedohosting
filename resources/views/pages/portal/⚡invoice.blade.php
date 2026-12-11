<?php

use App\Models\Invoice;
use App\Models\PaymentGateway;
use App\Models\Setting;
use App\Services\Billing\PaymentService;
use App\Services\Payments\GatewayManager;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Invoice')] class extends Component
{
    use WithFileUploads;

    public int $invoiceId;

    public $proof = null;

    public string $transferReference = '';

    public string $transferNotes = '';

    public ?int $gatewayId = null;

    public function mount(int $id): void
    {
        $invoice = auth()->user()->client->invoices()->findOrFail($id);
        $this->invoiceId = $invoice->id;
        $this->gatewayId = PaymentGateway::query()
            ->where('active', true)
            ->where('driver', '!=', 'manual')
            ->orderBy('sort_order')
            ->value('id');
    }

    public function invoice(): Invoice
    {
        return auth()->user()->client->invoices()->with(['items', 'payments.gateway'])->findOrFail($this->invoiceId);
    }

    public function submitTransfer(PaymentService $payments): void
    {
        $invoice = $this->invoice();

        if ($invoice->isPaid()) {
            return;
        }

        $this->validate([
            'transferReference' => 'required|string|max:120',
            'proof' => 'required|file|mimes:jpg,jpeg,png,pdf|max:4096',
        ], [
            'proof.required' => 'Upload proof of payment so we can verify your transfer.',
        ]);

        $path = $this->proof->store('payment-proofs', 'local');

        $payments->recordManual($invoice, $invoice->balance(), $this->transferReference, $path, $this->transferNotes ?: null);

        $this->reset(['proof', 'transferReference', 'transferNotes']);
        session()->flash('success', 'Payment submitted. We will verify it and activate your service shortly.');
    }

    public function payOnline(GatewayManager $gateways, PaymentService $payments)
    {
        $invoice = $this->invoice();

        if ($invoice->isPaid()) {
            return null;
        }

        $this->validate([
            'gatewayId' => ['required', 'integer', Rule::exists('payment_gateways', 'id')->where('active', true)],
        ], [
            'gatewayId.required' => 'Choose a payment method to continue.',
        ]);

        $gateway = PaymentGateway::query()->where('active', true)->findOrFail($this->gatewayId);
        $payment = $payments->startGatewayPayment($invoice, $gateway);

        try {
            $checkout = $gateways->createCheckout($gateway, $invoice, $payment);

            if (! empty($checkout['redirect'])) {
                return redirect()->away($checkout['redirect']);
            }
        } catch (\Throwable $e) {
            report($e);
            $this->addError('payment', 'The payment gateway is unavailable right now. Please use bank transfer.');
        }

        return null;
    }

    public function with(): array
    {
        $invoice = $this->invoice();

        return [
            'invoice' => $invoice,
            'gateways' => PaymentGateway::query()->where('active', true)->where('driver', '!=', 'manual')->orderBy('sort_order')->get(),
            'bank' => [
                'name' => Setting::get('bank_name', 'WEDO Hosting Ltd'),
                'account_name' => Setting::get('bank_account_name', 'WEDO Hosting'),
                'account_number' => Setting::get('bank_account_number', '0123456789'),
                'instructions' => Setting::get('bank_instructions', 'Use your invoice number as the transfer reference.'),
            ],
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex items-center gap-2 text-sm text-ink-500">
        <a href="{{ route('portal.invoices.index') }}" class="hover:text-ink-900">Invoices</a>
        <x-icon name="chevron-right" class="size-3.5" />
        <span class="font-medium text-ink-900">{{ $invoice->number }}</span>
    </div>

    <x-page-header :title="'Invoice '.$invoice->number" :subtitle="'Issued '.$invoice->issue_date?->format('M j, Y').' · Due '.$invoice->due_date?->format('M j, Y')">
        <x-slot:actions>
            <x-badge :color="$invoice->statusColor()">{{ $invoice->statusLabel() }}</x-badge>
            <a href="{{ route('portal.invoices.index') }}" class="wedo-btn-secondary">Back</a>
        </x-slot:actions>
    </x-page-header>

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif
    @error('payment') <x-alert type="error">{{ $message }}</x-alert> @enderror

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
                    @if ((float) $invoice->tax_total > 0)
                        <div class="flex justify-between text-ink-500"><span>Tax ({{ (float) $invoice->tax_rate }}%)</span><span><x-money :amount="$invoice->tax_total" :currency="$invoice->currency" /></span></div>
                    @endif
                    <div class="flex justify-between border-t border-ink-100 pt-2 font-bold text-ink-900"><span>Total</span><span><x-money :amount="$invoice->total" :currency="$invoice->currency" /></span></div>
                    <div class="flex justify-between text-ink-500"><span>Paid</span><span><x-money :amount="$invoice->amount_paid" :currency="$invoice->currency" /></span></div>
                    <div class="flex justify-between text-base font-bold text-wedo-600"><span>Balance due</span><span><x-money :amount="$invoice->balance()" :currency="$invoice->currency" /></span></div>
                </div>
            </x-panel>

            @if (! $invoice->isPaid())
                <x-panel title="Pay with bank transfer" subtitle="Upload proof and we'll verify your payment">
                    <form wire:submit="submitTransfer" class="space-y-4 p-5">
                        <div class="rounded-xl bg-ink-50 p-4 text-sm">
                            <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Bank details</p>
                            <div class="mt-2 grid gap-1 text-ink-700">
                                <p><span class="font-medium">Bank:</span> {{ $bank['name'] }}</p>
                                <p><span class="font-medium">Account name:</span> {{ $bank['account_name'] }}</p>
                                <p><span class="font-medium">Account number:</span> {{ $bank['account_number'] }}</p>
                                <p class="mt-1 text-xs text-ink-500">{{ $bank['instructions'] }}</p>
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="wedo-label">Transfer reference</label>
                                <input wire:model="transferReference" type="text" class="wedo-input" placeholder="e.g. bank transaction ID">
                                @error('transferReference') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="wedo-label">Proof of payment</label>
                                <input wire:model="proof" type="file" accept=".jpg,.jpeg,.png,.pdf" class="wedo-input file:mr-3 file:rounded-md file:border-0 file:bg-ink-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold">
                                @error('proof') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                <div wire:loading wire:target="proof" class="mt-1 text-xs text-ink-500">Uploading…</div>
                            </div>
                        </div>
                        <div>
                            <label class="wedo-label">Notes (optional)</label>
                            <textarea wire:model="transferNotes" rows="2" class="wedo-input" placeholder="Anything we should know?"></textarea>
                        </div>
                        <button type="submit" class="wedo-btn-primary" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="submitTransfer">Submit payment proof</span>
                            <span wire:loading wire:target="submitTransfer">Submitting…</span>
                        </button>
                    </form>
                </x-panel>
            @endif

            @if ($invoice->payments->isNotEmpty())
                <x-panel title="Payment history">
                    <div class="divide-y divide-ink-100">
                        @foreach ($invoice->payments as $payment)
                            <div class="flex items-center justify-between px-5 py-3.5">
                                <div>
                                    <p class="text-sm font-semibold text-ink-900">{{ ucfirst($payment->method) }} · {{ $payment->reference }}</p>
                                    <p class="text-xs text-ink-500">{{ $payment->created_at->format('M j, Y g:ia') }}</p>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm font-semibold"><x-money :amount="$payment->amount" :currency="$payment->currency" /></p>
                                    <x-badge :color="$payment->statusColor()">{{ ucfirst($payment->status) }}</x-badge>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </x-panel>
            @endif
        </div>

        <div class="space-y-6">
            <x-panel title="Invoice summary">
                <div class="space-y-3 p-5 text-sm">
                    <div class="flex justify-between"><span class="text-ink-500">Invoice</span><span class="font-medium">{{ $invoice->number }}</span></div>
                    <div class="flex justify-between"><span class="text-ink-500">Issued</span><span class="font-medium">{{ $invoice->issue_date?->format('M j, Y') }}</span></div>
                    <div class="flex justify-between"><span class="text-ink-500">Due</span><span class="font-medium">{{ $invoice->due_date?->format('M j, Y') }}</span></div>
                    <div class="flex justify-between"><span class="text-ink-500">Status</span><x-badge :color="$invoice->statusColor()">{{ $invoice->statusLabel() }}</x-badge></div>
                    <div class="flex justify-between border-t border-ink-100 pt-3"><span class="text-ink-500">Balance</span><span class="font-bold text-ink-900"><x-money :amount="$invoice->balance()" :currency="$invoice->currency" /></span></div>
                </div>
            </x-panel>

            @if (! $invoice->isPaid() && $gateways->isNotEmpty())
                <x-panel title="Pay online" subtitle="Secure card & wallet payments">
                    <div class="space-y-3 p-5">
                        @foreach ($gateways as $gateway)
                            <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-ink-200 p-3.5 has-[:checked]:border-wedo-500 has-[:checked]:bg-wedo-50/60">
                                <input type="radio" wire:model="gatewayId" value="{{ $gateway->id }}" class="size-4 text-wedo-500">
                                <div>
                                    <p class="text-sm font-semibold text-ink-900">{{ $gateway->label ?: $gateway->name }}</p>
                                    <p class="text-xs text-ink-500">{{ $gateway->test_mode ? 'Test mode' : 'Live' }}</p>
                                </div>
                            </label>
                        @endforeach
                        <button wire:click="payOnline" class="wedo-btn-primary w-full justify-center" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="payOnline">Pay <x-money :amount="$invoice->balance()" :currency="$invoice->currency" /></span>
                            <span wire:loading wire:target="payOnline">Redirecting…</span>
                        </button>
                    </div>
                </x-panel>
            @endif
        </div>
    </div>
</div>
