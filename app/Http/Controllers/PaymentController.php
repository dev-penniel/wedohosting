<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Services\Billing\PaymentService;
use App\Services\Payments\GatewayManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PaymentController extends Controller
{
    public function __construct(
        protected GatewayManager $gateways,
        protected PaymentService $payments,
    ) {}

    public function handleReturn(Request $request, string $gateway)
    {
        $payment = Payment::with(['invoice', 'gateway'])->where('reference', $request->query('reference'))->firstOrFail();
        $gatewayModel = $payment->gateway ?: PaymentGateway::where('driver', $gateway)->firstOrFail();

        try {
            $verified = $this->gateways->verify($gatewayModel, $payment);

            if ($verified) {
                $this->payments->approve($payment);

                return redirect()->route('portal.invoices.show', $payment->invoice_id)
                    ->with('success', 'Payment confirmed. Thank you!');
            }

            return redirect()->route('portal.invoices.show', $payment->invoice_id)
                ->with('error', 'We could not confirm the payment yet. If you were charged, contact support.');
        } catch (\Throwable $e) {
            Log::error('Payment verification failed', ['payment' => $payment->id, 'error' => $e->getMessage()]);

            return redirect()->route('portal.invoices.show', $payment->invoice_id)
                ->with('error', 'Payment verification failed. Please try again or contact support.');
        }
    }

    public function handleCancel(Request $request)
    {
        $payment = Payment::where('reference', $request->query('reference'))->first();

        if ($payment?->invoice_id) {
            return redirect()->route('portal.invoices.show', $payment->invoice_id)
                ->with('error', 'Payment was cancelled.');
        }

        return redirect()->route('portal.invoices.index')->with('error', 'Payment was cancelled.');
    }

    public function proof(Request $request, Payment $payment)
    {
        abort_unless($payment->proof_path, 404);

        $disk = Storage::disk('local');

        if (! $disk->exists($payment->proof_path)) {
            abort(404);
        }

        // Staff can view all proofs; clients may only view their own.
        $user = $request->user();
        $isStaff = $user?->canManage() ?? false;
        $ownsPayment = $user?->client && (int) $user->client->id === (int) $payment->client_id;

        abort_unless($isStaff || $ownsPayment, 403);

        return $disk->response($payment->proof_path);
    }
}
