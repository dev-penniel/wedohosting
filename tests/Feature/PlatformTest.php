<?php

use App\Models\EmailTemplate;
use App\Models\Invoice;
use App\Models\InvoiceReminder;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed();
});

test('admin pages render without errors', function () {
    $admin = User::where('email', 'test@example.com')->firstOrFail();

    $this->actingAs($admin);

    $components = [
        'pages::admin.dashboard',
        'pages::admin.clients',
        'pages::admin.products',
        'pages::admin.services',
        'pages::admin.domains',
        'pages::admin.registrars',
        'pages::admin.orders',
        'pages::admin.invoices',
        'pages::admin.payments',
        'pages::admin.servers',
        'pages::admin.support',
        'pages::admin.reports',
        'pages::admin.settings',
        'pages::admin.audit',
    ];

    foreach ($components as $component) {
        Livewire::test($component)->assertOk();
    }
});

test('admin detail pages render without errors', function () {
    $this->actingAs(User::where('email', 'test@example.com')->firstOrFail());

    $client = \App\Models\Client::firstOrFail();
    $invoice = Invoice::firstOrFail();
    $service = Service::firstOrFail();
    $order = \App\Models\Order::firstOrFail();
    $ticket = \App\Models\Ticket::firstOrFail();

    Livewire::test('pages::admin.client', ['id' => $client->id])->assertOk();
    Livewire::test('pages::admin.invoice', ['id' => $invoice->id])->assertOk();
    Livewire::test('pages::admin.service', ['id' => $service->id])->assertOk();
    Livewire::test('pages::admin.order', ['id' => $order->id])->assertOk();
    Livewire::test('pages::admin.ticket', ['id' => $ticket->id])->assertOk();
});

test('portal pages render for the signed in client', function () {
    $clientUser = User::where('email', 'client@wedo.test')->firstOrFail();
    $this->actingAs($clientUser);

    $service = $clientUser->client->services()->firstOrFail();
    $invoice = $clientUser->client->invoices()->firstOrFail();
    $ticket = $clientUser->client->tickets()->firstOrFail();

    Livewire::test('pages::portal.dashboard')->assertOk();
    Livewire::test('pages::portal.services')->assertOk();
    Livewire::test('pages::portal.service', ['id' => $service->id])->assertOk();
    Livewire::test('pages::portal.domains')->assertOk();
    Livewire::test('pages::portal.invoices')->assertOk();
    Livewire::test('pages::portal.invoice', ['id' => $invoice->id])->assertOk();
    Livewire::test('pages::portal.payments')->assertOk();
    Livewire::test('pages::portal.support')->assertOk();
    Livewire::test('pages::portal.ticket', ['id' => $ticket->id])->assertOk();
    Livewire::test('pages::portal.profile')->assertOk();
});

test('admin can save general, billing and bank settings', function () {
    $this->actingAs(User::where('email', 'test@example.com')->firstOrFail());

    Livewire::test('pages::admin.settings')
        ->set('companyName', 'WEDO Test Ltd')
        ->set('companyEmail', 'hello@wedo.test')
        ->set('defaultCurrency', 'USD')
        ->set('defaultTaxRate', '7.5')
        ->call('saveGeneral')
        ->assertHasNoErrors()
        ->assertSet('companyName', 'WEDO Test Ltd');

    expect(Setting::get('company_name'))->toBe('WEDO Test Ltd');
    expect(Setting::get('default_currency'))->toBe('USD');

    Livewire::test('pages::admin.settings')
        ->set('invoicePrefix', 'TEST')
        ->set('invoiceNextNumber', '900')
        ->set('invoiceDueDays', '14')
        ->call('saveBilling')
        ->assertHasNoErrors();

    expect(Setting::get('invoice_prefix'))->toBe('TEST');

    Livewire::test('pages::admin.settings')
        ->set('bankName', 'Test Bank')
        ->set('bankAccountName', 'WEDO Test')
        ->set('bankAccountNumber', '1234567890')
        ->call('saveBank')
        ->assertHasNoErrors();

    expect(Setting::get('bank_name'))->toBe('Test Bank');
});

test('admin can create and update a payment gateway', function () {
    $this->actingAs(User::where('email', 'test@example.com')->firstOrFail());

    Livewire::test('pages::admin.settings')
        ->call('openGateway')
        ->set('gatewayName', 'Stripe QA')
        ->set('gatewayDriver', 'stripe')
        ->set('gatewayCredentials.secret_key', 'sk_test_qa')
        ->set('gatewayCredentials.webhook_secret', 'whsec_qa')
        ->call('saveGateway')
        ->assertHasNoErrors();

    $gateway = PaymentGateway::where('name', 'Stripe QA')->firstOrFail();
    expect($gateway->credentials['secret_key'])->toBe('sk_test_qa');

    Livewire::test('pages::admin.settings')
        ->call('toggleGateway', $gateway->id);

    expect($gateway->fresh()->active)->toBeFalse();
});

test('admin can update an email template and create a reminder', function () {
    $this->actingAs(User::where('email', 'test@example.com')->firstOrFail());

    $template = EmailTemplate::firstOrFail();

    Livewire::test('pages::admin.settings')
        ->call('openTemplate', $template->id)
        ->set('templateSubject', 'Updated subject')
        ->call('saveTemplate')
        ->assertHasNoErrors();

    expect($template->fresh()->subject)->toBe('Updated subject');

    Livewire::test('pages::admin.settings')
        ->call('openReminder')
        ->set('reminderName', 'QA reminder')
        ->set('reminderTiming', 'after')
        ->set('reminderDays', '5')
        ->set('reminderTemplate', 'invoice_reminder')
        ->call('saveReminder')
        ->assertHasNoErrors();

    expect(InvoiceReminder::where('name', 'QA reminder')->exists())->toBeTrue();
});

test('admin can record a manual payment which settles the invoice', function () {
    $this->actingAs(User::where('email', 'test@example.com')->firstOrFail());

    $invoice = Invoice::where('status', Invoice::STATUS_UNPAID)->firstOrFail();
    $balance = $invoice->balance();

    Livewire::test('pages::admin.invoice', ['id' => $invoice->id])
        ->set('paymentAmount', (string) $balance)
        ->set('paymentMethod', 'bank_transfer')
        ->set('paymentReference', 'QA-REF-001')
        ->call('recordPayment')
        ->assertHasNoErrors();

    expect($invoice->fresh()->status)->toBe(Invoice::STATUS_PAID);
    expect(Payment::where('reference', 'QA-REF-001')->firstOrFail()->status)->toBe(Payment::STATUS_APPROVED);
});

test('client can submit bank transfer proof', function () {
    Storage::fake('local');

    $clientUser = User::where('email', 'client@wedo.test')->firstOrFail();
    $this->actingAs($clientUser);

    $invoice = $clientUser->client->invoices()
        ->whereIn('status', [Invoice::STATUS_UNPAID, Invoice::STATUS_OVERDUE, Invoice::STATUS_PARTIALLY_PAID])
        ->firstOrFail();

    Livewire::test('pages::portal.invoice', ['id' => $invoice->id])
        ->set('transferReference', 'TRF-QA-001')
        ->set('proof', UploadedFile::fake()->image('proof.png'))
        ->call('submitTransfer')
        ->assertHasNoErrors();

    $payment = Payment::where('reference', 'TRF-QA-001')->firstOrFail();

    expect($payment->proof_path)->not->toBeNull();
    expect(Storage::disk('local')->exists($payment->proof_path))->toBeTrue();
    expect($payment->status)->toBe(Payment::STATUS_PENDING);
});

test('guest checkout creates a client, order and invoice', function () {
    $product = \App\Models\Product::where('slug', 'business')->firstOrFail();

    Livewire::test('pages::store.checkout', ['slug' => $product->slug])
        ->set('firstName', 'Ada')
        ->set('lastName', 'Lovelace')
        ->set('email', 'ada'.uniqid().'@example.test')
        ->set('phone', '+2348000000000')
        ->set('country', 'NG')
        ->set('password', 'password123')
        ->set('agree', true)
        ->call('placeOrder')
        ->assertHasNoErrors()
        ->assertRedirect();

    expect(\App\Models\Client::where('first_name', 'Ada')->exists())->toBeTrue();
    expect(\App\Models\Order::where('client_id', \App\Models\Client::where('first_name', 'Ada')->value('id'))->exists())->toBeTrue();
});

test('admin can suspend a service without a WHM account', function () {
    $this->actingAs(User::where('email', 'test@example.com')->firstOrFail());

    $service = Service::where('status', Service::STATUS_ACTIVE)
        ->whereNull('username')
        ->first();

    if (! $service) {
        $service = Service::where('status', Service::STATUS_ACTIVE)->firstOrFail();
        $service->update(['server_id' => null, 'username' => null]);
    }

    Livewire::test('pages::admin.services')
        ->call('applyAction', $service->id, 'suspend')
        ->assertHasNoErrors();

    expect($service->fresh()->status)->toBe(Service::STATUS_SUSPENDED);
});

test('client cannot access admin pages', function () {
    $this->actingAs(User::where('email', 'client@wedo.test')->firstOrFail())
        ->get('/admin')
        ->assertForbidden();
});

test('admin is redirected away from the client portal', function () {
    $this->actingAs(User::where('email', 'test@example.com')->firstOrFail())
        ->get('/portal')
        ->assertRedirect(route('admin.dashboard'));
});

test('stripe webhooks reject invalid signatures', function () {
    $gateway = PaymentGateway::where('driver', 'stripe')->first();

    $gateway
        ? $gateway->update(['credentials' => ['secret_key' => 'sk_qa', 'webhook_secret' => 'whsec_qa'], 'active' => true])
        : PaymentGateway::create([
            'name' => 'Stripe Webhook QA',
            'driver' => 'stripe',
            'credentials' => ['secret_key' => 'sk_qa', 'webhook_secret' => 'whsec_qa'],
            'active' => true,
        ]);

    $this->call('POST', '/webhooks/stripe', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => 't=123,v1=bogus',
    ], json_encode(['id' => 'evt_bad']))->assertStatus(400);
});

test('stripe webhooks approve payments once and are idempotent', function () {    $gateway = PaymentGateway::where('driver', 'stripe')->first();

    $gateway
        ? $gateway->update(['credentials' => ['secret_key' => 'sk_qa', 'webhook_secret' => 'whsec_qa2'], 'active' => true])
        : PaymentGateway::create([
            'name' => 'Stripe Webhook QA 2',
            'driver' => 'stripe',
            'credentials' => ['secret_key' => 'sk_qa', 'webhook_secret' => 'whsec_qa2'],
            'active' => true,
        ]);

    $invoice = Invoice::where('status', Invoice::STATUS_UNPAID)->firstOrFail();

    $payment = Payment::create([
        'client_id' => $invoice->client_id,
        'invoice_id' => $invoice->id,
        'reference' => 'WH-QA-'.uniqid(),
        'method' => 'stripe',
        'amount' => 10,
        'currency' => $invoice->currency,
        'status' => Payment::STATUS_PENDING,
    ]);

    $payload = json_encode([
        'id' => 'evt_qa_'.uniqid(),
        'type' => 'checkout.session.completed',
        'data' => ['object' => ['client_reference_id' => $payment->reference]],
    ]);

    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_qa2');

    $headers = [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
    ];

    $this->call('POST', '/webhooks/stripe', [], [], [], $headers, $payload)->assertOk();

    expect($payment->fresh()->status)->toBe(Payment::STATUS_APPROVED);

    $this->call('POST', '/webhooks/stripe', [], [], [], $headers, $payload)->assertOk();

    expect(\App\Models\WebhookEvent::where('gateway', 'stripe')->count())->toBe(1);
});

test('guests can search domains from the storefront', function () {
    $component = Livewire::test('pages::store.domains')
        ->set('search', 'wedohost')
        ->call('searchDomain')
        ->assertHasNoErrors()
        ->assertSet('searched', true);

    expect($component->get('results'))->not->toBeEmpty();
});

test('clients can update their profile', function () {
    $clientUser = User::where('email', 'client@wedo.test')->firstOrFail();
    $this->actingAs($clientUser);

    Livewire::test('pages::portal.profile')
        ->set('phone', '+2348111111111')
        ->set('company', 'QA Company')
        ->call('updateProfile')
        ->assertHasNoErrors();

    expect($clientUser->client->fresh()->company)->toBe('QA Company');
    expect($clientUser->client->fresh()->phone)->toBe('+2348111111111');
});

test('admin can create a client with a portal login', function () {
    $this->actingAs(User::where('email', 'test@example.com')->firstOrFail());

    $email = 'grace'.uniqid().'@example.test';

    Livewire::test('pages::admin.clients')
        ->call('openCreate')
        ->set('firstName', 'Grace')
        ->set('lastName', 'Hopper')
        ->set('email', $email)
        ->set('phone', '+2348022222222')
        ->set('country', 'NG')
        ->set('currency', 'USD')
        ->set('createPortalUser', true)
        ->set('password', 'password123')
        ->call('save')
        ->assertHasNoErrors();

    $client = \App\Models\Client::where('email', $email)->firstOrFail();
    expect($client->user_id)->not->toBeNull();
    expect($client->user->role)->toBe(User::ROLE_CLIENT);
});

test('admin can create a product with cycle pricing', function () {
    $this->actingAs(User::where('email', 'test@example.com')->firstOrFail());

    Livewire::test('pages::admin.products')
        ->call('openCreate')
        ->set('name', 'QA Reseller')
        ->set('type', 'reseller')
        ->set('price', '199')
        ->set('prices.annually', '1999')
        ->call('save')
        ->assertHasNoErrors();

    $product = \App\Models\Product::where('name', 'QA Reseller')->firstOrFail();
    expect($product->slug)->toBe('qa-reseller');
    expect((float) $product->prices()->where('cycle', 'annually')->value('price'))->toBe(1999.0);
});

test('template emails render placeholders and are logged', function () {
    \Illuminate\Support\Facades\Mail::fake();

    $service = app(\App\Services\Mail\EmailService::class);
    $sent = $service->sendTemplate('invoice_created', 'client@wedo.test', [
        'client_name' => 'Ada Lovelace',
        'invoice_number' => 'INV-QA-1',
        'invoice_total' => '9,000.00',
        'due_date' => 'Dec 31, 2026',
        'company_name' => 'WEDO Hosting',
    ]);

    expect($sent)->toBeTrue();
    expect(\App\Models\EmailLog::where('to_email', 'client@wedo.test')->firstOrFail()->status)->toBe('sent');
});

test('admin can create a staff account', function () {
    $this->actingAs(User::where('email', 'test@example.com')->firstOrFail());

    $email = 'staff'.uniqid().'@wedo.test';

    Livewire::test('pages::admin.settings')
        ->call('openStaff')
        ->set('staffName', 'New Agent')
        ->set('staffEmail', $email)
        ->set('staffPassword', 'password123')
        ->set('staffRole', 'staff')
        ->call('saveStaff')
        ->assertHasNoErrors();

    $user = User::where('email', $email)->firstOrFail();
    expect($user->role)->toBe(User::ROLE_STAFF);
    expect($user->canManage())->toBeTrue();
});

test('orders are only fulfilled once the invoice is fully paid', function () {
    $client = \App\Models\Client::firstOrFail();
    $orders = app(\App\Services\Billing\OrderService::class);
    $payments = app(\App\Services\Billing\PaymentService::class);

    $order = $orders->place($client, [[
        'type' => 'hosting',
        'description' => 'QA hosting plan',
        'billing_cycle' => 'monthly',
        'quantity' => 1,
        'unit_price' => 100,
    ]]);

    $invoice = $order->invoices()->firstOrFail();

    $payments->approve($payments->recordManual($invoice, 40, 'PART-QA-1'));

    expect($order->fresh()->status)->toBe(\App\Models\Order::STATUS_PENDING);
    expect(\App\Models\Service::where('order_id', $order->id)->count())->toBe(0);

    $invoice->refresh();
    $payments->approve($payments->recordManual($invoice, $invoice->balance(), 'PART-QA-2'));

    expect($order->fresh()->status)->toBe(\App\Models\Order::STATUS_ACTIVE);
    expect(\App\Models\Service::where('order_id', $order->id)->count())->toBe(1);
});

test('client can edit DNS records for their own domain', function () {
    $clientUser = User::where('email', 'client@wedo.test')->firstOrFail();
    $this->actingAs($clientUser);

    $domain = $clientUser->client->domains()->whereNotNull('registrar_id')->firstOrFail();

    $component = Livewire::test('pages::portal.domains')
        ->call('openDns', $domain->id)
        ->set('dnsRecords.0.type', 'A')
        ->set('dnsRecords.0.name', '@')
        ->set('dnsRecords.0.value', '203.0.113.10')
        ->set('dnsRecords.0.ttl', 3600)
        ->call('saveDns')
        ->assertHasNoErrors();

    expect($component->get('dnsError'))->toBe('');
    expect($component->get('dnsSuccess'))->not->toBe('');
});

test('clients cannot open records belonging to other clients', function () {
    $clientUser = User::where('email', 'client@wedo.test')->firstOrFail();
    $this->actingAs($clientUser);

    $otherClient = \App\Models\Client::where('id', '!=', $clientUser->client->id)->firstOrFail();
    $otherInvoice = Invoice::where('client_id', $otherClient->id)->firstOrFail();
    $otherService = Service::where('client_id', $otherClient->id)->firstOrFail();
    $otherTicket = \App\Models\Ticket::where('client_id', $otherClient->id)->firstOrFail();

    $this->get(route('portal.invoices.show', $otherInvoice->id))->assertNotFound();
    $this->get(route('portal.services.show', $otherService->id))->assertNotFound();
    $this->get(route('portal.support.show', $otherTicket->id))->assertNotFound();
});

test('inactive users are logged out of protected areas', function () {
    $user = User::where('email', 'client@wedo.test')->firstOrFail();
    $user->update(['is_active' => false]);

    $this->actingAs($user)
        ->get('/portal')
        ->assertRedirect(route('login'));

    $this->assertGuest();
});
