<?php

namespace App\Services\Billing;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentService
{
    public function __construct(protected InvoiceService $invoices) {}

    public function startGatewayPayment(Invoice $invoice, PaymentGateway $gateway, ?float $amount = null): Payment
    {
        return Payment::create([
            'client_id' => $invoice->client_id,
            'invoice_id' => $invoice->id,
            'gateway_id' => $gateway->id,
            'reference' => 'WEDO-'.strtoupper(Str::random(14)),
            'method' => $gateway->driver,
            'amount' => $amount ?? $invoice->balance(),
            'currency' => $invoice->currency,
            'status' => Payment::STATUS_PENDING,
            'paid_at' => now(),
        ]);
    }

    public function recordManual(Invoice $invoice, float $amount, string $reference, ?string $proofPath = null, ?string $notes = null): Payment
    {
        return Payment::create([
            'client_id' => $invoice->client_id,
            'invoice_id' => $invoice->id,
            'reference' => $reference,
            'method' => 'bank_transfer',
            'amount' => $amount,
            'currency' => $invoice->currency,
            'status' => Payment::STATUS_PENDING,
            'proof_path' => $proofPath,
            'notes' => $notes,
            'paid_at' => now(),
        ]);
    }

    public function approve(Payment $payment, ?int $adminId = null): Payment
    {
        return DB::transaction(function () use ($payment, $adminId) {
            $payment->update([
                'status' => Payment::STATUS_APPROVED,
                'verified_by' => $adminId ?? auth()->id(),
                'verified_at' => now(),
            ]);

            if ($payment->invoice) {
                $this->invoices->applyPayment($payment->invoice, $payment);

                $invoice = $payment->invoice->fresh();

                if ($invoice->isPaid() && $invoice->order) {
                    app(OrderService::class)->finalize($invoice->order);
                }
            }

            return $payment->fresh();
        });
    }

    public function decline(Payment $payment, ?int $adminId = null): Payment
    {
        $payment->update([
            'status' => Payment::STATUS_DECLINED,
            'verified_by' => $adminId ?? auth()->id(),
            'verified_at' => now(),
        ]);

        return $payment->fresh();
    }
}
