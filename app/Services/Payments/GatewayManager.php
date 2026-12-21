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
     * Currencies explicitly supported by each gateway driver. ZAR is supported
     * by all three online gateways and is the platform default.
     *
     * @var array<string, array<int, string>>
     */
    protected const SUPPORTED_CURRENCIES = [
        'paypal' => [
            'AUD', 'BRL', 'CAD', 'CHF', 'CZK', 'DKK', 'EUR', 'GBP', 'HKD', 'HUF',
            'ILS', 'JPY', 'MXN', 'MYR', 'NOK', 'NZD', 'PHP', 'PLN', 'SEK', 'SGD',
            'THB', 'TWD', 'USD', 'ZAR',
        ],
        'paystack' => ['EGP', 'GHS', 'KES', 'NGN', 'USD', 'XOF', 'ZAR'],
        'stripe' => [
            'AUD', 'CAD', 'CHF', 'EUR', 'GBP', 'HKD', 'INR', 'JPY', 'KES', 'MXN',
            'NOK', 'NZD', 'PLN', 'SEK', 'SGD', 'USD', 'ZAR',
        ],
    ];

    public function supportsCurrency(PaymentGateway $gateway, string $currency): bool
    {
        $supported = self::SUPPORTED_CURRENCIES[$gateway->driver] ?? null;

        return $supported === null || in_array(strtoupper(trim($currency)), $supported, true);
    }

    protected function assertSupportedCurrency(PaymentGateway $gateway, ?string $currency): string
    {
        $currency = strtoupper(trim((string) ($currency ?: wedo_default_currency())));

        if ($currency === '' || ! $this->supportsCurrency($gateway, $currency)) {
            throw new RuntimeException('This payment method does not support '.($currency ?: 'this').' payments.');
        }

        return $currency;
    }

    protected function minorUnits(float $amount): int
    {
        return (int) round($amount * 100);
    }

    /**
     * Create a gateway checkout and return redirect information.
     *
     * @return array{redirect?: string, manual?: bool, message?: string}
     */
    public function createCheckout(PaymentGateway $gateway, Invoice $invoice, Payment $payment): array
    {
        if ($gateway->driver !== 'manual') {
            $this->assertSupportedCurrency($gateway, $invoice->currency ?: $payment->currency);
        }

        return match ($gateway->driver) {
            'paypal' => $this->paypalCheckout($gateway, $invoice, $payment),
            'paystack' => $this->paystackCheckout($gateway, $invoice, $payment),
            'stripe' => $this->stripeCheckout($gateway, $invoice, $payment),
            default => ['manual' => true],
        };
    }

    public function verify(PaymentGateway $gateway, Payment $payment): bool
    {
        $this->assertSupportedCurrency($gateway, $payment->currency);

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
        [, $base] = $this->paypalCredentials($gateway);
        $token = $this->paypalToken($gateway);
        $currency = strtoupper((string) ($invoice->currency ?: $payment->currency ?: wedo_default_currency()));

        $response = Http::withToken($token)
            ->withHeaders(['PayPal-Request-Id' => 'invoice-'.$invoice->id.'-'.$payment->id])
            ->post($base.'/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => $invoice->number,
                    'custom_id' => (string) $invoice->id,
                    'invoice_id' => $invoice->number,
                    'amount' => [
                        'currency_code' => $currency,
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
            Log::error('PayPal checkout failed', [
                'gateway_id' => $gateway->id,
                'status' => $response->status(),
            ]);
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
        $currency = strtoupper((string) ($payment->currency ?: wedo_default_currency()));

        $response = Http::withToken($token)
            ->withHeaders(['PayPal-Request-Id' => 'capture-'.$payment->reference])
            ->post($base.'/v2/checkout/orders/'.$payment->transaction_id.'/capture');

        if ($response->successful() && $this->paypalResponseMatches($payment, $response->json(), $currency)) {
            return true;
        }

        $lookup = Http::withToken($token)->get($base.'/v2/checkout/orders/'.$payment->transaction_id);

        return $lookup->successful() && $this->paypalResponseMatches($payment, $lookup->json(), $currency);
    }

    protected function paypalResponseMatches(Payment $payment, array $data, string $currency): bool
    {
        if (($data['status'] ?? null) !== 'COMPLETED') {
            return false;
        }

        $unit = $data['purchase_units'][0] ?? [];
        $capture = $unit['payments']['captures'][0] ?? null;
        $amount = is_array($capture) && isset($capture['amount']) ? $capture['amount'] : ($unit['amount'] ?? null);

        if (! is_array($amount)) {
            return false;
        }

        $paidCurrency = strtoupper((string) ($amount['currency_code'] ?? ''));
        $paidValue = (float) ($amount['value'] ?? 0);

        return $paidCurrency === $currency
            && $paidValue + 0.00001 >= (float) $payment->amount;
    }

    protected function paystackCheckout(PaymentGateway $gateway, Invoice $invoice, Payment $payment): array
    {
        $credentials = $gateway->credentials ?? [];
        $currency = strtoupper((string) ($invoice->currency ?: wedo_default_currency()));
        $response = Http::withToken($credentials['secret_key'] ?? '')
            ->post('https://api.paystack.co/transaction/initialize', [
                'email' => $invoice->client->email,
                'amount' => $this->minorUnits((float) $payment->amount),
                'currency' => $currency,
                'reference' => $payment->reference,
                'callback_url' => route('payments.return', ['gateway' => 'paystack', 'reference' => $payment->reference]),
                'metadata' => ['invoice_id' => $invoice->id, 'payment_id' => $payment->id],
            ]);

        if ($response->failed() || ! $response->json('status')) {
            Log::error('Paystack initialize failed', [
                'gateway_id' => $gateway->id,
                'status' => $response->status(),
            ]);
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
        $amount = $this->minorUnits((float) $payment->amount);
        $currency = strtoupper((string) ($payment->currency ?: wedo_default_currency()));

        return ($data['status'] ?? null) === 'success'
            && strtoupper((string) ($data['currency'] ?? '')) === $currency
            && (int) ($data['amount'] ?? 0) >= $amount;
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
        $currency = strtoupper((string) ($invoice->currency ?: wedo_default_currency()));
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
                'line_items[0][price_data][currency]' => strtolower($currency),
                'line_items[0][price_data][product_data][name]' => 'Invoice '.$invoice->number,
                'line_items[0][price_data][unit_amount]' => $this->minorUnits((float) $payment->amount),
                'line_items[0][quantity]' => 1,
            ]);

        if ($response->failed()) {
            Log::error('Stripe checkout failed', [
                'gateway_id' => $gateway->id,
                'status' => $response->status(),
            ]);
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

        if (! $response->successful() || $response->json('payment_status') !== 'paid') {
            return false;
        }

        $currency = strtoupper((string) ($payment->currency ?: wedo_default_currency()));
        $paidCurrency = strtoupper((string) $response->json('currency'));

        return $paidCurrency === $currency
            && (int) $response->json('amount_total', 0) >= $this->minorUnits((float) $payment->amount);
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
