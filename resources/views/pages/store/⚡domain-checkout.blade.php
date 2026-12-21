<?php

use App\Jobs\SendTemplateEmailJob;
use App\Models\Client;
use App\Models\PaymentGateway;
use App\Models\Setting;
use App\Models\TldPrice;
use App\Models\User;
use App\Services\Billing\OrderService;
use App\Services\Billing\PaymentService;
use App\Services\Payments\GatewayManager;
use App\Services\Registrar\RegistrarManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::store')] #[Title('Domain checkout')] class extends Component
{
    public string $domain = '';

    public ?bool $available = null;

    public bool $checked = false;

    public string $checkError = '';

    public string $availabilityMessage = '';

    public string $tld = '';

    public float $price = 0.0;

    public float $renewPrice = 0.0;

    public string $firstName = '';

    public string $lastName = '';

    public string $email = '';

    public string $phone = '';

    public string $company = '';

    public string $address1 = '';

    public string $city = '';

    public string $state = '';

    public string $postcode = '';

    public string $country = 'ZA';

    public string $password = '';

    public ?int $gatewayId = null;

    public bool $agree = false;

    public bool $orderPlaced = false;

    public function mount(string $domain): void
    {
        $this->domain = $this->normalizeDomain($domain);
        $this->prefillClient();

        if (! $this->validDomain($this->domain)) {
            $this->checked = true;
            $this->available = null;
            $this->checkError = 'Enter a valid domain name, for example yourbrand.com.';

            Log::warning('Domain checkout opened with an invalid domain', ['domain' => $domain]);

            return;
        }

        $this->resolvePrice();

        if ($this->checkError === '') {
            $this->checkAvailability();
        }

        $this->checked = true;
    }

    protected function normalizeDomain(string $domain): string
    {
        $domain = strtolower(trim($domain));
        $domain = preg_replace('#^https?://#i', '', $domain) ?? $domain;

        return rtrim($domain, '/.');
    }

    protected function validDomain(string $domain): bool
    {
        return (bool) preg_match('/^(?!-)[a-z0-9-]{1,63}(\.[a-z]{2,})+$/i', $domain);
    }

    protected function prefillClient(): void
    {
        if (! auth()->check()) {
            return;
        }

        $this->email = auth()->user()->email;

        if ($client = auth()->user()->client) {
            $this->firstName = $client->first_name;
            $this->lastName = $client->last_name;
            $this->phone = (string) $client->phone;
            $this->company = (string) $client->company;
            $this->address1 = (string) $client->address1;
            $this->city = (string) $client->city;
            $this->state = (string) $client->state;
            $this->postcode = (string) $client->postcode;
            $this->country = $client->country ?: 'ZA';
        }
    }

    public function currency(): string
    {
        $clientCurrency = auth()->check() ? auth()->user()->client?->currency : null;

        return strtoupper((string) ($clientCurrency ?: wedo_default_currency()));
    }

    protected function resolvePrice(): void
    {
        $this->checkError = '';
        $this->tld = strtolower(substr($this->domain, strrpos($this->domain, '.') + 1));

        $price = TldPrice::query()->where('tld', $this->tld)->where('active', true)->first();

        if (! $price) {
            $this->price = 0.0;
            $this->checkError = 'Registration for .'.$this->tld.' is not available right now.';

            Log::warning('Domain checkout blocked: TLD pricing unavailable', [
                'domain' => $this->domain,
                'tld' => $this->tld,
            ]);

            return;
        }

        $this->price = $price->retailPrice('register');
        $this->renewPrice = $price->retailPrice('renew');
    }

    protected function checkAvailability(): void
    {
        $this->checked = false;
        $this->checkError = '';
        $this->availabilityMessage = '';
        $this->available = null;
        $registrars = app(RegistrarManager::class);

        try {
            $result = $registrars->checkAvailability($this->domain);
            $this->available = $result['available'] ?? null;
            $this->availabilityMessage = (string) ($result['message'] ?? '');

            if ($this->available === null) {
                $this->checkError = 'We could not verify availability right now. Please try again.';
            }
        } catch (\Throwable $e) {
            $this->available = null;
            $this->checkError = 'We could not verify availability right now. Please try again.';

            Log::warning('Domain checkout availability check failed', [
                'domain' => $this->domain,
                'error' => $e->getMessage(),
            ]);
        }

        $this->checked = true;
    }

    public function refreshAvailability(): void
    {
        $this->resetErrorBag('domain');
        $this->checkError = '';
        $this->checked = false;

        if (! $this->validDomain($this->domain)) {
            $this->checkError = 'Enter a valid domain name, for example yourbrand.com.';
            $this->checked = true;

            return;
        }

        if ($this->tld === '' || $this->price <= 0) {
            $this->resolvePrice();

            if ($this->checkError !== '') {
                $this->checked = true;

                return;
            }
        }

        $this->checkAvailability();
    }

    public function placeOrder(OrderService $orders, PaymentService $payments, GatewayManager $gateways, RegistrarManager $registrars)
    {
        $this->resetValidation();

        if ($this->orderPlaced) {
            $this->addError('domain', 'This domain order has already been submitted.');

            return null;
        }

        if (auth()->check()) {
            // Never let a signed-in client change their account email from the checkout payload.
            $this->email = (string) auth()->user()->email;
        }

        $this->domain = $this->normalizeDomain($this->domain);

        if (! $this->validDomain($this->domain)) {
            $this->addError('domain', 'Enter a valid domain name, for example yourbrand.com.');
            Log::warning('Domain checkout validation failed: invalid domain', ['domain' => $this->domain]);

            return null;
        }

        if ($this->price <= 0 || $this->tld === '') {
            $this->resolvePrice();

            if ($this->checkError !== '' || $this->price <= 0) {
                $this->addError('domain', $this->checkError ?: 'Domain pricing is not configured for this extension.');

                return null;
            }
        }

        $rules = [
            'firstName' => 'required|string|max:80',
            'lastName' => 'required|string|max:80',
            'email' => 'required|email|max:190',
            'phone' => 'required|string|max:40',
            'address1' => 'required|string|max:190',
            'city' => 'required|string|max:100',
            'state' => 'required|string|max:100',
            'postcode' => 'required|string|max:20',
            'country' => 'required|string|size:2',
            'agree' => 'accepted',
            'gatewayId' => ['nullable', Rule::exists('payment_gateways', 'id')->where('active', true)],
        ];

        if (! auth()->check()) {
            $rules['password'] = 'required|string|min:8';
        }

        try {
            $this->validate($rules, [
                'agree.accepted' => 'Please accept the terms of service to continue.',
            ]);
        } catch (ValidationException $e) {
            Log::warning('Domain checkout validation failed', [
                'domain' => $this->domain,
                'fields' => array_keys($e->errors()),
            ]);

            throw $e;
        }

        if (! auth()->check() && User::query()->where('email', $this->email)->exists()) {
            $this->addError('email', 'An account already exists for this email. Please log in to continue.');
            Log::warning('Domain checkout validation failed: existing account email', ['domain' => $this->domain]);

            return null;
        }

        $lock = Cache::lock('domain-checkout:'.sha1(strtolower($this->email).'|'.$this->domain), 60);

        if (! $lock->get()) {
            $this->addError('domain', 'A checkout for this domain is already being processed. Please wait a moment.');
            Log::warning('Domain checkout duplicate submission blocked', ['domain' => $this->domain]);

            return null;
        }

        try {
            // Re-check right before creating the order so stale search results can't
            // be sold as available.
            try {
                $availability = $registrars->checkAvailability($this->domain);
            } catch (\Throwable $e) {
                $this->available = null;
                $this->checkError = 'We could not verify availability right now. Please try again.';
                $this->addError('domain', $this->checkError);

                Log::warning('Domain checkout re-check failed', [
                    'domain' => $this->domain,
                    'error' => $e->getMessage(),
                ]);

                return null;
            }

            $this->available = $availability['available'] ?? null;
            $this->availabilityMessage = (string) ($availability['message'] ?? '');

            if ($this->available !== true) {
                $message = $this->available === false
                    ? 'This domain is no longer available for registration.'
                    : 'We could not verify availability right now. Please try again.';

                $this->addError('domain', $message);

                Log::warning('Domain checkout blocked: domain not available', [
                    'domain' => $this->domain,
                    'available' => $this->available,
                    'status' => $availability['status'] ?? null,
                ]);

                return null;
            }

            [$order, $invoice, $client] = DB::transaction(function () use ($orders) {
                $user = auth()->user();

                if (! $user) {
                    $user = User::create([
                        'name' => trim($this->firstName.' '.$this->lastName),
                        'email' => $this->email,
                        'password' => Hash::make($this->password),
                        'role' => User::ROLE_CLIENT,
                        'phone' => $this->phone,
                        'is_active' => true,
                    ]);
                    // email_verified_at is not mass assignable; the checkout itself verifies the email.
                    $user->forceFill(['email_verified_at' => now()])->save();
                }

                $client = Client::query()->where('user_id', $user->id)->first()
                    ?? Client::query()->whereNull('user_id')->where('email', $user->email)->first();

                if (! $client) {
                    $client = Client::create([
                        'user_id' => $user->id,
                        'first_name' => $this->firstName,
                        'last_name' => $this->lastName,
                        'company' => $this->company ?: null,
                        'email' => $this->email,
                        'phone' => $this->phone,
                        'address1' => $this->address1,
                        'city' => $this->city,
                        'state' => $this->state,
                        'postcode' => $this->postcode,
                        'country' => $this->country,
                        'currency' => $this->currency(),
                        'status' => Client::STATUS_ACTIVE,
                    ]);
                } else {
                    $client->update([
                        'user_id' => $client->user_id ?: $user->id,
                        'first_name' => $this->firstName,
                        'last_name' => $this->lastName,
                        'company' => $this->company ?: $client->company,
                        'phone' => $this->phone,
                        'address1' => $this->address1,
                        'city' => $this->city,
                        'state' => $this->state,
                        'postcode' => $this->postcode,
                        'country' => $this->country,
                    ]);
                }

                if (! auth()->check()) {
                    Auth::login($user);
                }

                $order = $orders->place($client, [[
                    'type' => 'domain',
                    'description' => 'Domain registration — '.$this->domain.' (1 year)',
                    'domain' => $this->domain,
                    'billing_cycle' => 'annually',
                    'quantity' => 1,
                    'unit_price' => $this->price,
                ]], [
                    'currency' => $client->currency,
                    'notes' => 'Domain registration checkout.',
                ]);

                return [$order, $order->invoices()->first(), $client];
            });

            $this->orderPlaced = true;
            $invoice->load('client');

            Log::info('Domain order placed', [
                'domain' => $this->domain,
                'order_id' => $order->id,
                'order_number' => $order->number,
                'invoice_id' => $invoice->id,
                'client_id' => $client->id,
                'amount' => $this->price,
            ]);

            if ($this->gatewayId) {
                $gateway = PaymentGateway::query()->where('active', true)->findOrFail($this->gatewayId);
                $payment = $payments->startGatewayPayment($invoice, $gateway);

                try {
                    $checkout = $gateways->createCheckout($gateway, $invoice, $payment);

                    if (! empty($checkout['redirect'])) {
                        return redirect()->away($checkout['redirect']);
                    }
                } catch (\Throwable $e) {
                    Log::error('Domain checkout payment gateway failed', [
                        'domain' => $this->domain,
                        'invoice_id' => $invoice->id,
                        'gateway_id' => $gateway->id,
                        'error' => $e->getMessage(),
                    ]);
                    report($e);

                    return redirect()->route('portal.invoices.show', $invoice->id)
                        ->with('error', 'Your order was created but we could not connect to the payment gateway. Please complete payment for invoice '.$invoice->number.' below.');
                }
            }

            SendTemplateEmailJob::dispatch('invoice_created', $invoice->client->email, [
                'client_name' => $invoice->client->fullName(),
                'invoice_number' => $invoice->number,
                'invoice_total' => wedo_money((float) $invoice->total, $invoice->currency),
                'due_date' => $invoice->due_date?->format('M j, Y'),
                'company_name' => Setting::get('company_name', 'WEDO Hosting'),
            ]);

            return redirect()->route('portal.invoices.show', $invoice->id)
                ->with('success', 'Domain order placed. Complete payment to activate your domain registration.');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Domain order placement failed', [
                'domain' => $this->domain,
                'email' => $this->email,
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);
            report($e);

            $this->addError('domain', 'We could not place your order right now. Please try again or contact support.');

            return null;
        } finally {
            $lock->release();
        }
    }

    public function with(): array
    {
        $taxRate = (float) Setting::get('default_tax_rate', 0);
        $tax = round($this->price * ($taxRate / 100), 2);

        return [
            'gateways' => PaymentGateway::query()->where('active', true)->where('driver', '!=', 'manual')->orderBy('sort_order')->get(),
            'taxRate' => $taxRate,
            'tax' => $tax,
            'total' => round($this->price + $tax, 2),
            'currency' => $this->currency(),
        ];
    }
}; ?>

<div>
    <section class="border-b border-ink-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6">
            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-wedo-600">Domain checkout</p>
            <h1 class="mt-2 break-all text-3xl font-extrabold tracking-tight text-ink-900">{{ $domain ?: 'Domain registration' }}</h1>
            <p class="mt-1 text-sm text-ink-500">Register your domain for 1 year. Registration starts after payment is confirmed.</p>
        </div>
    </section>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-10 sm:px-6">
        @if ($checkError)
            <x-alert type="error">{{ $checkError }}</x-alert>
        @elseif ($available === false)
            <x-alert type="error">
                {{ $domain }} is already registered{{ $availabilityMessage && ! str_contains(strtolower($availabilityMessage), 'already') ? ' ('.$availabilityMessage.')' : '' }}.
                Try searching for another name.
            </x-alert>
        @elseif (! $checked)
            <x-alert type="info">Checking availability…</x-alert>
        @endif

        @error('domain') <x-alert type="error">{{ $message }}</x-alert> @enderror

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('store.domains') }}" class="wedo-btn-secondary wedo-btn-sm">Search another domain</a>
            <button type="button" wire:click="refreshAvailability" wire:loading.attr="disabled" class="wedo-btn-secondary wedo-btn-sm disabled:cursor-not-allowed disabled:opacity-60">
                <span wire:loading.remove wire:target="refreshAvailability">Re-check availability</span>
                <span wire:loading wire:target="refreshAvailability">Checking…</span>
            </button>
        </div>

        @if ($available === true && ! $checkError)
            <form wire:submit="placeOrder">
                <div class="grid gap-8 lg:grid-cols-3">
                    <div class="space-y-6 lg:col-span-2">
                        @error('payment') <x-alert type="error">{{ $message }}</x-alert> @enderror

                        <x-panel title="1. Domain">
                            <dl class="grid gap-4 p-5 sm:grid-cols-2">
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Domain name</dt>
                                    <dd class="mt-1 break-all text-sm font-bold text-ink-900">{{ $domain }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Availability</dt>
                                    <dd class="mt-1"><x-badge color="green">Available</x-badge></dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Registration term</dt>
                                    <dd class="mt-1 text-sm font-semibold text-ink-900">1 year</dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-ink-400">Renewal price</dt>
                                    <dd class="mt-1 text-sm font-semibold text-ink-900">{{ wedo_money($renewPrice, $currency) }} / year</dd>
                                </div>
                            </dl>
                        </x-panel>

                        <x-panel title="2. Account & registrant details">
                            <div class="grid gap-4 p-5 sm:grid-cols-2">
                                <div>
                                    <label class="wedo-label">First name</label>
                                    <input wire:model="firstName" type="text" class="wedo-input" autocomplete="given-name">
                                    @error('firstName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="wedo-label">Last name</label>
                                    <input wire:model="lastName" type="text" class="wedo-input" autocomplete="family-name">
                                    @error('lastName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="wedo-label">Email address</label>
                                    <input wire:model="email" type="email" class="wedo-input" autocomplete="email" @disabled(auth()->check())>
                                    @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="wedo-label">Phone</label>
                                    <input wire:model="phone" type="text" class="wedo-input" autocomplete="tel">
                                    @error('phone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="wedo-label">Company (optional)</label>
                                    <input wire:model="company" type="text" class="wedo-input">
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="wedo-label">Address</label>
                                    <input wire:model="address1" type="text" class="wedo-input" autocomplete="street-address">
                                    @error('address1') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="wedo-label">City</label>
                                    <input wire:model="city" type="text" class="wedo-input">
                                    @error('city') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="wedo-label">State / region</label>
                                    <input wire:model="state" type="text" class="wedo-input">
                                    @error('state') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="wedo-label">Postal code</label>
                                    <input wire:model="postcode" type="text" class="wedo-input">
                                    @error('postcode') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="wedo-label">Country</label>
                                    <select wire:model="country" class="wedo-select">
                                        @foreach (['ZA' => 'South Africa', 'NG' => 'Nigeria', 'GH' => 'Ghana', 'KE' => 'Kenya', 'GB' => 'United Kingdom', 'US' => 'United States', 'CA' => 'Canada'] as $code => $label)
                                            <option value="{{ $code }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @error('country') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>

                                @guest
                                    <div class="sm:col-span-2">
                                        <label class="wedo-label">Create a password</label>
                                        <input wire:model="password" type="password" class="wedo-input" autocomplete="new-password">
                                        @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                        <p class="mt-1 text-xs text-ink-400">You'll use this to sign in to the client area.</p>
                                    </div>
                                @endguest
                            </div>
                        </x-panel>

                        <x-panel title="3. Payment method">
                            <div class="space-y-3 p-5">
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 {{ ! $gatewayId ? 'border-wedo-500 bg-wedo-50/60' : 'border-ink-200' }}">
                                    <input type="radio" wire:model="gatewayId" value="" class="mt-0.5 size-4 text-wedo-500">
                                    <div>
                                        <p class="text-sm font-semibold text-ink-900">Bank transfer</p>
                                        <p class="text-xs text-ink-500">Pay by transfer and upload proof of payment. Your domain registers after verification.</p>
                                    </div>
                                </label>

                                @foreach ($gateways as $gateway)
                                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-ink-200 p-4 has-[:checked]:border-wedo-500 has-[:checked]:bg-wedo-50/60">
                                        <input type="radio" wire:model="gatewayId" value="{{ $gateway->id }}" class="mt-0.5 size-4 text-wedo-500">
                                        <div>
                                            <p class="text-sm font-semibold text-ink-900">{{ $gateway->label ?: $gateway->name }}</p>
                                            <p class="text-xs text-ink-500">{{ $gateway->instructions ?: 'Secure online payment.' }}</p>
                                        </div>
                                    </label>
                                @endforeach
                                @error('gatewayId') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>
                        </x-panel>
                    </div>

                    <div class="lg:sticky lg:top-24 lg:self-start">
                        <div class="wedo-card overflow-hidden">
                            <div class="border-b border-ink-100 px-5 py-4">
                                <h2 class="text-sm font-semibold text-ink-900">Order summary</h2>
                            </div>
                            <div class="space-y-3 px-5 py-4 text-sm">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="break-all font-medium text-ink-900">{{ $domain }}</p>
                                        <p class="text-xs text-ink-500">Domain registration · 1 year</p>
                                    </div>
                                    <span class="font-semibold text-ink-900">{{ wedo_money($price, $currency) }}</span>
                                </div>
                                @if ($taxRate > 0)
                                    <div class="flex items-center justify-between text-ink-500">
                                        <span>Tax ({{ $taxRate }}%)</span>
                                        <span>{{ wedo_money($tax, $currency) }}</span>
                                    </div>
                                @endif
                                <div class="flex items-center justify-between border-t border-ink-100 pt-3">
                                    <span class="font-semibold text-ink-900">Total due</span>
                                    <span class="text-xl font-extrabold text-ink-900">{{ wedo_money($total, $currency) }}</span>
                                </div>
                            </div>
                            <div class="border-t border-ink-100 p-5">
                                <label class="flex items-start gap-2.5 text-xs text-ink-600">
                                    <input type="checkbox" wire:model="agree" class="mt-0.5 size-4 rounded border-ink-300 text-wedo-500">
                                    <span>I agree to the terms of service, acceptable use policy and privacy policy.</span>
                                </label>
                                @error('agree') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror

                                <button type="submit" class="wedo-btn-primary mt-4 w-full justify-center disabled:cursor-not-allowed disabled:opacity-60" wire:loading.attr="disabled" wire:target="placeOrder">
                                    <span wire:loading.remove wire:target="placeOrder">Place order · {{ wedo_money($total, $currency) }}</span>
                                    <span wire:loading wire:target="placeOrder">Processing…</span>
                                </button>
                                <p class="mt-3 text-center text-[11px] text-ink-400">Secure checkout · Registration begins after payment</p>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        @endif
    </div>
</div>
