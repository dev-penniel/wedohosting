<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentGateway;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GatewayManager
{
    /**
     * Create a gateway checkout and return redirect information.
     *
     * @return array{redirect?: string, manual?: bool, message?: string}
     */
    public function createCheckout(PaymentGateway $gateway, Invoice $invoice, Payment $payment): array
    {
        return match ($gateway->driver) {
            'paypal' => $this->paypalCheckout($gateway, $invoice, $payment),
            'paystack' => $this->paystackCheckout($gateway, $invoice, $payment),
            'stripe' => $this->stripeCheckout($gateway, $invoice, $payment),
            default => ['manual' => true],
        };
    }

    public function verify(PaymentGateway $gateway, Payment $payment): bool
    {
        return match ($gateway->driver) {
            'paypal' => $this->paypalVerify($gateway, $payment),
            'paystack' => $this->paystackVerify($gateway, $payment),
            'stripe' => $this->stripeVerify($gateway, $payment),
            default => false,
        };
    }

    public function verifyWebhookSignature(PaymentGateway $gateway, string $payload, array $headers): bool
    {
        return match ($gateway->driver) {
            'paystack' => $this->paystackSignature($gateway, $payload, $headers),
            'stripe' => $this->stripeSignature($gateway, $payload, $headers),
            default => true,
        };
    }

    protected function paypalCredentials(PaymentGateway $gateway): array
    {
        $credentials = $gateway->credentials ?? [];
        $base = ($credentials['mode'] ?? 'sandbox') === 'live'
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';

        return [$credentials, $base];
    }

    protected function paypalToken(PaymentGateway $gateway): string
    {
        [$credentials, $base] = $this->paypalCredentials($gateway);

        $response = Http::asForm()
            ->withBasicAuth($credentials['client_id'] ?? '', $credentials['client_secret'] ?? '')
            ->post($base.'/v1/oauth2/token', ['grant_type' => 'client_credentials']);

        if ($response->failed() || empty($response->json('access_token'))) {
            throw new RuntimeException('Unable to authenticate with PayPal. '.$response->body());
        }

        return $response->json('access_token');
    }

    protected function paypalCheckout(PaymentGateway $gateway, Invoice $invoice, Payment $payment): array
    {
        [$credentials, $base] = $this->paypalCredentials($gateway);
        $token = $this->paypalToken($gateway);

        $response = Http::withToken($token)
            ->withHeaders(['PayPal-Request-Id' => 'invoice-'.$invoice->id.'-'.$payment->id])
            ->post($base.'/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => $invoice->number,
                    'custom_id' => (string) $invoice->id,
                    'invoice_id' => $invoice->number,
                    'amount' => [
                        'currency_code' => $invoice->currency,
                        'value' => number_format($payment->amount, 2, '.', ''),
                    ],
                ]],
                'application_context' => [
                    'brand_name' => config('app.name'),
                    'user_action' => 'PAY_NOW',
                    'return_url' => route('payments.return', ['gateway' => 'paypal', 'reference' => $payment->reference]),
                    'cancel_url' => route('payments.cancel', ['reference' => $payment->reference]),
                ],
            ]);

        if ($response->failed()) {
            Log::error('PayPal checkout failed', ['body' => $response->body()]);
            throw new RuntimeException('PayPal could not create the order.');
        }

        $payment->update(['transaction_id' => $response->json('id')]);
        $link = collect($response->json('links', []))->firstWhere('rel', 'approve');

        return ['redirect' => $link['href'] ?? null];
    }

    protected function paypalVerify(PaymentGateway $gateway, Payment $payment): bool
    {
        [, $base] = $this->paypalCredentials($gateway);
        $token = $this->paypalToken($gateway);

        $response = Http::withToken($token)
            ->withHeaders(['PayPal-Request-Id' => 'capture-'.$payment->reference])
            ->post($base.'/v2/checkout/orders/'.$payment->transaction_id.'/capture');

        if ($response->successful() && in_array($response->json('status'), ['COMPLETED', 'APPROVED'], true)) {
            return true;
        }

        $lookup = Http::withToken($token)->get($base.'/v2/checkout/orders/'.$payment->transaction_id);

        return $lookup->successful() && $lookup->json('status') === 'COMPLETED';
    }

    protected function paystackCheckout(PaymentGateway $gateway, Invoice $invoice, Payment $payment): array
    {
        $credentials = $gateway->credentials ?? [];
        $response = Http::withToken($credentials['secret_key'] ?? '')
            ->post('https://api.paystack.co/transaction/initialize', [
                'email' => $invoice->client->email,
                'amount' => (int) round($payment->amount * 100),
                'currency' => $invoice->currency,
                'reference' => $payment->reference,
                'callback_url' => route('payments.return', ['gateway' => 'paystack', 'reference' => $payment->reference]),
                'metadata' => ['invoice_id' => $invoice->id, 'payment_id' => $payment->id],
            ]);

        if ($response->failed() || ! $response->json('status')) {
            Log::error('Paystack initialize failed', ['body' => $response->body()]);
            throw new RuntimeException('Paystack could not initialize the transaction.');
        }

        $payment->update(['transaction_id' => $response->json('data.reference')]);

        return ['redirect' => $response->json('data.authorization_url')];
    }

    protected function paystackVerify(PaymentGateway $gateway, Payment $payment): bool
    {
        $credentials = $gateway->credentials ?? [];
        $response = Http::withToken($credentials['secret_key'] ?? '')
            ->get('https://api.paystack.co/transaction/verify/'.($payment->transaction_id ?: $payment->reference));

        if ($response->failed()) {
            return false;
        }

        $data = $response->json('data', []);
        $amount = (int) round($payment->amount * 100);

        return ($data['status'] ?? null) === 'success' && (int) ($data['amount'] ?? 0) >= $amount;
    }

    protected function paystackSignature(PaymentGateway $gateway, string $payload, array $headers): bool
    {
        $secret = ($gateway->credentials ?? [])['secret_key'] ?? '';
        $signature = $headers['x-paystack-signature'][0] ?? $headers['x-paystack-signature'] ?? '';

        return hash_equals(hash_hmac('sha512', $payload, $secret), is_array($signature) ? $signature[0] : $signature);
    }

    protected function stripeCheckout(PaymentGateway $gateway, Invoice $invoice, Payment $payment): array
    {
        $credentials = $gateway->credentials ?? [];
        $response = Http::withToken($credentials['secret_key'] ?? '')
            ->asForm()
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment',
                'client_reference_id' => $payment->reference,
                'customer_email' => $invoice->client->email,
                'success_url' => route('payments.return', ['gateway' => 'stripe', 'reference' => $payment->reference]).'?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => route('payments.cancel', ['reference' => $payment->reference]),
                'metadata[invoice_id]' => $invoice->id,
                'metadata[payment_id]' => $payment->id,
                'line_items[0][price_data][currency]' => strtolower($invoice->currency),
                'line_items[0][price_data][product_data][name]' => 'Invoice '.$invoice->number,
                'line_items[0][price_data][unit_amount]' => (int) round($payment->amount * 100),
                'line_items[0][quantity]' => 1,
            ]);

        if ($response->failed()) {
            Log::error('Stripe checkout failed', ['body' => $response->body()]);
            throw new RuntimeException('Stripe could not create the checkout session.');
        }

        $payment->update(['transaction_id' => $response->json('id')]);

        return ['redirect' => $response->json('url')];
    }

    protected function stripeVerify(PaymentGateway $gateway, Payment $payment): bool
    {
        $credentials = $gateway->credentials ?? [];
        $sessionId = $payment->transaction_id ?: request('session_id');
        $response = Http::withToken($credentials['secret_key'] ?? '')
            ->get('https://api.stripe.com/v1/checkout/sessions/'.$sessionId);

        return $response->successful() && ($response->json('payment_status') === 'paid');
    }

    protected function stripeSignature(PaymentGateway $gateway, string $payload, array $headers): bool
    {
        $secret = ($gateway->credentials ?? [])['webhook_secret'] ?? '';
        $header = $headers['stripe-signature'][0] ?? $headers['stripe-signature'] ?? '';
        $header = is_array($header) ? $header[0] : $header;

        $parts = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $parts[$key][] = $value;
        }

        $timestamp = $parts['t'][0] ?? null;
        if (! $timestamp) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        return collect($parts['v1'] ?? [])->contains(fn ($signature) => hash_equals($expected, $signature));
    }
}
