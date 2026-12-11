<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\WebhookEvent;
use App\Services\Billing\PaymentService;
use App\Services\Payments\GatewayManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function __construct(
        protected GatewayManager $gateways,
        protected PaymentService $payments,
    ) {}

    public function handle(Request $request, string $gateway)
    {
        $gatewayModel = PaymentGateway::query()->where('driver', $gateway)->firstOrFail();
        $payload = $request->getContent();
        $data = json_decode($payload, true) ?: [];

        if (! $this->gateways->verifyWebhookSignature($gatewayModel, $payload, $request->headers->all())) {
            return response()->json(['message' => 'Invalid signature'], 400);
        }

        $eventId = match ($gateway) {
            'paystack' => (string) ($data['data']['reference'] ?? $data['event'] ?? ''),
            'stripe' => (string) ($data['id'] ?? ''),
            'paypal' => (string) ($data['id'] ?? ''),
            default => (string) ($data['id'] ?? uniqid('evt_', true)),
        };

        if ($eventId === '') {
            $eventId = uniqid('evt_', true);
        }

        $event = WebhookEvent::firstOrCreate(
            ['gateway' => $gateway, 'event_id' => $eventId],
            ['payload' => $data, 'status' => 'received'],
        );

        if (! $event->wasRecentlyCreated) {
            return response()->json(['message' => 'Already processed']);
        }

        try {
            DB::transaction(function () use ($gateway, $data, $event) {
                $reference = match ($gateway) {
                    'paystack' => $data['data']['reference'] ?? null,
                    'stripe' => $data['data']['object']['client_reference_id'] ?? null,
                    'paypal' => $data['resource']['custom_id'] ?? null,
                    default => null,
                };

                $payment = Payment::query()
                    ->where('reference', $reference)
                    ->orWhere('transaction_id', $reference)
                    ->first();

                if ($payment && $payment->status === Payment::STATUS_PENDING) {
                    $this->payments->approve($payment);
                }

                $event->update(['status' => 'processed', 'processed_at' => now()]);
            });
        } catch (\Throwable $e) {
            $event->update(['status' => 'failed', 'error' => $e->getMessage()]);
            Log::error('Webhook processing failed', ['gateway' => $gateway, 'error' => $e->getMessage()]);

            return response()->json(['message' => 'Processing error'], 500);
        }

        return response()->json(['message' => 'OK']);
    }
}
