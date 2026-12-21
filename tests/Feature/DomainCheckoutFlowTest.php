<?php

use App\Jobs\RegisterDomainJob;
use App\Jobs\SendTemplateEmailJob;
use App\Models\Client;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Registrar;
use App\Models\TldPrice;
use App\Models\User;
use App\Services\Billing\PaymentService;
use App\Services\Registrar\RegistrarManager;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed();
    Queue::fake([SendTemplateEmailJob::class]);
    Sleep::fake();
});

function flowRegistrar(array $overrides = []): Registrar
{
    return Registrar::create(array_merge([
        'name' => 'DNA Flow '.uniqid(),
        'driver' => 'domainnameapi',
        'username' => '7f3c1a28-9e4b-4c51-b1d2-0a6e5f8c3d94',
        'api_key' => 'flow-secret-api-key',
        'sandbox' => true,
        'active' => true,
        'default_margin' => 20,
        'nameservers' => ['ns1.example.com', 'ns2.example.com'],
    ], $overrides));
}

function flowTld(string $tld = 'com', array $overrides = []): TldPrice
{
    return TldPrice::create(array_merge([
        'tld' => $tld,
        'register_price' => 10,
        'renew_price' => 12,
        'transfer_price' => 10,
        'margin_percent' => 20,
        'active' => true,
    ], $overrides));
}

/**
 * Fake DNA availability searches and registration responses.
 *
 * @param  array<string, string>  $statuses  domain => AVAILABLE|NOTAVAILABLE
 * @param  array<int, string>  $failures  domains whose search endpoint returns HTTP 500
 */
function flowFakeDomainApi(array $statuses = [], array $failures = []): void
{
    Http::fake(function ($request) use ($statuses, $failures) {
        $url = $request->url();

        if (str_contains($url, '/domains/register-with-contacts')) {
            return Http::response([
                'success' => true,
                'message' => 'Domain registration successful',
                'domainId' => '3c9a7e14-82b5-4d60-9f31-c7e8a05b6d42',
                'status' => 'Active',
                'expirationDate' => now()->addYear()->format('Y-m-d\TH:i:s'),
            ], 200);
        }

        if (str_contains($url, '/domains/search')) {
            $domain = (string) ($request['domainName'] ?? '');

            if (in_array($domain, $failures, true)) {
                return Http::response([
                    'success' => false,
                    'error' => ['code' => 'E500', 'message' => 'Upstream failed'],
                ], 500);
            }

            $status = $statuses[$domain] ?? $statuses['*'] ?? 'AVAILABLE';
            $available = $status === 'AVAILABLE';

            return Http::response([
                'success' => true,
                'code' => $available ? '1000' : '2302',
                'info' => [
                    'domainName' => $domain,
                    'status' => $status,
                    'reason' => $available ? null : 'Domain exists',
                    'isPremium' => false,
                    'isDocumentRequired' => false,
                    'price' => 8.5,
                    'currency' => 'USD',
                ],
            ], 200);
        }

        return Http::response(['success' => true], 200);
    });
}

function flowClient(string $email = 'flow-client@example.test'): Client
{
    $user = User::create([
        'name' => 'Ada Lovelace',
        'email' => $email,
        'password' => 'password',
        'role' => User::ROLE_CLIENT,
        'phone' => '+2348012345678',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    return Client::create([
        'user_id' => $user->id,
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'email' => $email,
        'phone' => '+2348012345678',
        'address1' => '12 Analytical Engine Way',
        'city' => 'Lagos',
        'state' => 'Lagos',
        'postcode' => '100001',
        'country' => 'NG',
        'currency' => 'NGN',
        'status' => Client::STATUS_ACTIVE,
    ]);
}

function flowDomain(Client $client, Registrar $registrar, string $name = 'flowbrand.com'): Domain
{
    return Domain::create([
        'client_id' => $client->id,
        'registrar_id' => $registrar->id,
        'domain' => $name,
        'tld' => substr($name, strrpos($name, '.') + 1),
        'status' => 'pending',
        'auto_renew' => true,
        'privacy' => true,
        'locked' => true,
        'amount' => 12,
    ]);
}

function flowGuestData(array $overrides = []): array
{
    return array_merge([
        'firstName' => 'Ada',
        'lastName' => 'Lovelace',
        'email' => 'ada.'.uniqid().'@example.test',
        'phone' => '+2348012345678',
        'address1' => '12 Analytical Engine Way',
        'city' => 'Lagos',
        'state' => 'Lagos',
        'postcode' => '100001',
        'country' => 'NG',
        'password' => 'password123',
        'agree' => true,
    ], $overrides);
}

test('storefront domain search shows accurate results and links available domains to checkout', function () {
    flowRegistrar();
    $com = flowTld('com');
    $net = flowTld('net');
    flowFakeDomainApi(['newbrand.com' => 'AVAILABLE', 'newbrand.net' => 'NOTAVAILABLE']);

    $component = Livewire::test('pages::store.domains')
        ->set('search', 'newbrand.com')
        ->call('searchDomain')
        ->assertHasNoErrors()
        ->assertSet('searched', true)
        ->assertSee('newbrand.com')
        ->assertSee('Available now')
        ->assertSee('Already registered');

    $results = collect($component->get('results'))->keyBy('domain');

    expect($results['newbrand.com']['available'])->toBeTrue();
    expect($results['newbrand.com']['error'])->toBeFalse();
    expect($results['newbrand.com']['register_price'])->toEqual($com->retailPrice('register'));
    expect($results['newbrand.net']['available'])->toBeFalse();
    expect($results['newbrand.net']['error'])->toBeFalse();
    expect($results['newbrand.net']['register_price'])->toEqual($net->retailPrice('register'));

    $component->assertSeeHtml('href="'.route('store.domain-checkout', 'newbrand.com').'"');
    $component->assertDontSeeHtml('href="'.route('store.domain-checkout', 'newbrand.net').'"');
    $component->assertSeeHtml('wire:loading.attr="disabled"');

    // Two TLDs, one request each — the search must not query each domain twice.
    Http::assertSentCount(2);
});

test('storefront domain search does not mark failed checks as available', function () {
    flowRegistrar();
    flowTld('com');
    flowTld('net');
    flowFakeDomainApi(['failedbrand.net' => 'AVAILABLE'], ['failedbrand.com']);

    $component = Livewire::test('pages::store.domains')
        ->set('search', 'failedbrand')
        ->call('searchDomain')
        ->assertHasNoErrors()
        ->assertSee('Could not verify availability')
        ->assertDontSeeHtml('href="'.route('store.domain-checkout', 'failedbrand.com').'"')
        ->assertSeeHtml('href="'.route('store.domain-checkout', 'failedbrand.net').'"');

    $results = collect($component->get('results'))->keyBy('domain');

    expect($results['failedbrand.com']['available'])->toBeNull();
    expect($results['failedbrand.com']['error'])->toBeTrue();
    expect($results['failedbrand.net']['available'])->toBeTrue();

    // The failed TLD is retried twice; the successful TLD only once.
    Http::assertSentCount(4);
    Sleep::assertSleptTimes(2);
});

test('storefront search recovers from temporary registrar failures instead of reporting unknown', function () {
    flowRegistrar();
    flowTld('com');
    flowTld('net');

    $calls = ['recoverbrand.com' => 0, 'recoverbrand.net' => 0];

    Http::fake(function ($request) use (&$calls) {
        $domain = (string) ($request['domainName'] ?? '');
        $calls[$domain] = ($calls[$domain] ?? 0) + 1;

        if ($domain === 'recoverbrand.com' && $calls[$domain] === 1) {
            throw new ConnectionException('cURL error 28: Operation timed out');
        }

        if ($domain === 'recoverbrand.net' && $calls[$domain] === 1) {
            return Http::response([
                'success' => false,
                'error' => ['code' => 'E503', 'message' => 'Service temporarily unavailable'],
            ], 503);
        }

        return Http::response([
            'success' => true,
            'info' => [
                'domainName' => $domain,
                'status' => $domain === 'recoverbrand.com' ? 'AVAILABLE' : 'NOTAVAILABLE',
                'reason' => $domain === 'recoverbrand.com' ? null : 'Domain exists',
                'isPremium' => false,
                'isDocumentRequired' => false,
            ],
        ], 200);
    });

    $component = Livewire::test('pages::store.domains')
        ->set('search', 'recoverbrand')
        ->call('searchDomain')
        ->assertHasNoErrors()
        ->assertSee('Available now')
        ->assertSee('Already registered')
        ->assertDontSee('Could not verify availability');

    $results = collect($component->get('results'))->keyBy('domain');

    expect($results['recoverbrand.com']['available'])->toBeTrue();
    expect($results['recoverbrand.net']['available'])->toBeFalse();
    expect($calls)->toBe(['recoverbrand.com' => 2, 'recoverbrand.net' => 2]);

    // Both TLDs failed once and were retried together, without losing either result.
    // (The fake does not record the request that threw a connection exception.)
    Http::assertSentCount(3);
    Sleep::assertSleptTimes(1);
});

test('storefront domain search reports missing registrar without marking names available', function () {
    flowTld('com');
    Http::fake();

    $component = Livewire::test('pages::store.domains')
        ->set('search', 'noragbrand')
        ->call('searchDomain')
        ->assertHasNoErrors()
        ->assertSee('Could not verify availability')
        ->assertSee('No active domain registrar is configured.')
        ->assertDontSeeHtml('href="'.route('store.domain-checkout', 'noragbrand.com').'"');

    $result = $component->get('results')[0];

    expect($result['domain'])->toBe('noragbrand.com');
    expect($result['available'])->toBeNull();
    expect($result['error'])->toBeTrue();

    Http::assertNothingSent();
});

test('storefront search rejects inputs that have no usable domain name', function () {
    flowRegistrar();
    flowTld('com');
    Http::fake();

    Livewire::test('pages::store.domains')
        ->set('search', '!!')
        ->call('searchDomain')
        ->assertHasErrors(['search'])
        ->assertSet('searched', false);

    Livewire::test('pages::store.home')
        ->set('search', 'a')
        ->call('searchDomain')
        ->assertHasErrors(['search'])
        ->assertSet('searched', false);

    Http::assertNothingSent();
});

test('homepage domain search links available domains directly to checkout', function () {
    flowRegistrar();
    flowTld('com');
    flowFakeDomainApi(['homebrand.com' => 'AVAILABLE']);

    $component = Livewire::test('pages::store.home')
        ->set('search', 'homebrand')
        ->call('searchDomain')
        ->assertHasNoErrors()
        ->assertSet('searched', true);

    $component->assertSeeHtml('href="'.route('store.domain-checkout', 'homebrand.com').'"');

    expect($component->get('results')[0]['available'])->toBeTrue();
    Http::assertSentCount(1);
});

test('exact searched domain stays first even when taken and suggestions are capped at four', function () {
    flowRegistrar();

    foreach (['com', 'net', 'org', 'io', 'co', 'xyz'] as $tld) {
        flowTld($tld);
    }

    flowFakeDomainApi([
        'prioritybrand.net' => 'NOTAVAILABLE',
        'prioritybrand.com' => 'AVAILABLE',
        'prioritybrand.org' => 'AVAILABLE',
        'prioritybrand.io' => 'NOTAVAILABLE',
        'prioritybrand.co' => 'AVAILABLE',
    ]);

    $component = Livewire::test('pages::store.domains')
        ->set('search', 'PriorityBrand.net')
        ->call('searchDomain')
        ->assertHasNoErrors()
        ->assertSee('Already registered')
        ->assertSeeInOrder(['prioritybrand.net', 'Alternative suggestions', 'prioritybrand.com']);

    $results = $component->get('results');

    expect($results)->toHaveCount(5);
    expect($results[0]['domain'])->toBe('prioritybrand.net');
    expect($results[0]['primary'])->toBeTrue();
    expect($results[0]['available'])->toBeFalse();
    expect(array_column(array_slice($results, 1), 'domain'))->toBe([
        'prioritybrand.com',
        'prioritybrand.org',
        'prioritybrand.io',
        'prioritybrand.co',
    ]);
    expect(array_column(array_slice($results, 1), 'primary'))->each->toBeFalse();

    // The user's requested domain is never replaced by an available suggestion.
    $component->assertDontSeeHtml('href="'.route('store.domain-checkout', 'prioritybrand.net').'"');
    $component->assertSeeHtml('href="'.route('store.domain-checkout', 'prioritybrand.com').'"');

    // Five domains are checked: the exact request plus four suggestions.
    Http::assertSentCount(5);
});

test('bare search shows the .com primary result first and at most four alternatives', function () {
    flowRegistrar();

    foreach (['net', 'org', 'io', 'co', 'xyz', 'com'] as $tld) {
        flowTld($tld);
    }

    flowFakeDomainApi(['barebrand.com' => 'AVAILABLE']);

    $component = Livewire::test('pages::store.domains')
        ->set('search', 'barebrand')
        ->call('searchDomain')
        ->assertHasNoErrors();

    $results = $component->get('results');

    expect($results)->toHaveCount(5);
    expect($results[0]['domain'])->toBe('barebrand.com');
    expect($results[0]['available'])->toBeTrue();
    expect(array_column(array_slice($results, 1), 'domain'))->toBe([
        'barebrand.net',
        'barebrand.org',
        'barebrand.io',
        'barebrand.co',
    ]);
    expect(collect($results)->pluck('domain'))->not->toContain('barebrand.xyz');

    Http::assertSentCount(5);
});

test('homepage search keeps the exact requested domain first and limits suggestions to four', function () {
    flowRegistrar();

    foreach (['com', 'net', 'org', 'io', 'co', 'xyz'] as $tld) {
        flowTld($tld);
    }

    flowFakeDomainApi([
        'homepriority.xyz' => 'NOTAVAILABLE',
        'homepriority.com' => 'AVAILABLE',
    ]);

    $component = Livewire::test('pages::store.home')
        ->set('search', 'homepriority.xyz')
        ->call('searchDomain')
        ->assertHasNoErrors()
        ->assertSeeInOrder(['homepriority.xyz', 'Alternative suggestions', 'homepriority.com']);

    $results = $component->get('results');

    expect($results)->toHaveCount(5);
    expect($results[0]['domain'])->toBe('homepriority.xyz');
    expect($results[0]['available'])->toBeFalse();
    expect(array_column(array_slice($results, 1), 'domain'))->toBe([
        'homepriority.com',
        'homepriority.net',
        'homepriority.org',
        'homepriority.io',
    ]);
    expect(collect($results)->pluck('domain'))->not->toContain('homepriority.co');

    Http::assertSentCount(5);
});

test('exact searched domain is still checked first when its extension has no active price', function () {
    flowRegistrar();
    flowTld('com');
    flowTld('net');
    flowFakeDomainApi(['unpriced.xyz' => 'AVAILABLE', 'unpriced.com' => 'NOTAVAILABLE']);

    $component = Livewire::test('pages::store.domains')
        ->set('search', 'unpriced.xyz')
        ->call('searchDomain')
        ->assertHasNoErrors()
        ->assertSee('unpriced.xyz')
        ->assertSee('Pricing unavailable');

    $results = $component->get('results');

    expect($results[0]['domain'])->toBe('unpriced.xyz');
    expect($results[0]['available'])->toBeTrue();
    expect($results[0]['register_price'])->toBeNull();
    expect(array_column(array_slice($results, 1), 'domain'))->toBe(['unpriced.com', 'unpriced.net']);

    // Unpriced availability cannot be ordered until pricing is configured.
    $component->assertDontSeeHtml('href="'.route('store.domain-checkout', 'unpriced.xyz').'"');
});

test('domainnameapi batch availability checks each unique domain once and preserves order', function () {
    $registrar = flowRegistrar();
    flowFakeDomainApi(['a.example.test' => 'AVAILABLE', 'b.example.test' => 'NOTAVAILABLE']);

    $results = app(RegistrarManager::class)->driver($registrar)->checkAvailabilityMany([
        'a.example.test',
        'b.example.test',
        'A.EXAMPLE.TEST',
    ]);

    expect($results)->toHaveCount(2);
    expect($results[0]['domain'])->toBe('a.example.test');
    expect($results[0]['available'])->toBeTrue();
    expect($results[1]['domain'])->toBe('b.example.test');
    expect($results[1]['available'])->toBeFalse();

    Http::assertSentCount(2);
});

test('domainnameapi batch retries only failed domains and waits for every result', function () {
    $registrar = flowRegistrar();
    $calls = ['slow.example.test' => 0, 'quick.example.test' => 0];

    Http::fake(function ($request) use (&$calls) {
        $domain = (string) ($request['domainName'] ?? '');
        $calls[$domain]++;

        if ($domain === 'slow.example.test' && $calls[$domain] === 1) {
            throw new ConnectionException('cURL error 28: Operation timed out');
        }

        return Http::response([
            'success' => true,
            'info' => [
                'domainName' => $domain,
                'status' => $domain === 'slow.example.test' ? 'NOTAVAILABLE' : 'AVAILABLE',
                'isPremium' => false,
                'isDocumentRequired' => false,
            ],
        ], 200);
    });

    $results = app(RegistrarManager::class)->driver($registrar)->checkAvailabilityMany([
        'slow.example.test',
        'quick.example.test',
    ]);

    expect(array_column($results, 'domain'))->toBe(['slow.example.test', 'quick.example.test']);
    expect($results[0]['available'])->toBeFalse();
    expect($results[1]['available'])->toBeTrue();
    expect($calls)->toBe(['slow.example.test' => 2, 'quick.example.test' => 1]);

    // The successful lookup was not repeated when the failed one was retried.
    // (The fake does not record the request that threw a connection exception.)
    Http::assertSentCount(2);
    Sleep::assertSleptTimes(1);
});

test('domainnameapi availability check retries transient failures before returning a result', function () {
    $registrar = flowRegistrar();
    $attempts = 0;

    Http::fake(function () use (&$attempts) {
        $attempts++;

        if ($attempts < 3) {
            return Http::response([
                'success' => false,
                'error' => ['code' => 'E503', 'message' => 'Service temporarily unavailable'],
            ], 503);
        }

        return Http::response([
            'success' => true,
            'info' => [
                'domainName' => 'retry.example.test',
                'status' => 'AVAILABLE',
                'isPremium' => false,
                'isDocumentRequired' => false,
            ],
        ], 200);
    });

    $result = app(RegistrarManager::class)->driver($registrar)->checkAvailability('retry.example.test');

    expect($result['available'])->toBeTrue();
    expect($attempts)->toBe(3);
    Sleep::assertSleptTimes(2);
});

test('domainnameapi does not retry non-transient availability errors', function () {
    $registrar = flowRegistrar();
    $requests = 0;

    Http::fake(function () use (&$requests) {
        $requests++;

        return Http::response([
            'success' => false,
            'error' => ['code' => 'AUTH', 'message' => 'Invalid API key'],
        ], 401);
    });

    $result = app(RegistrarManager::class)->driver($registrar)->checkAvailability('invalid.example.test');

    expect($result['available'])->toBeNull();
    expect($result['error'])->toBeTrue();
    expect($requests)->toBe(1);
    Sleep::assertNeverSlept();
});

test('domainnameapi batch availability returns unknown results on connection failures', function () {
    $registrar = flowRegistrar();
    $attempts = 0;

    Http::fake(function () use (&$attempts) {
        $attempts++;

        throw new ConnectionException('cURL error 28: Operation timed out');
    });

    $results = app(RegistrarManager::class)->driver($registrar)->checkAvailabilityMany(['down.example.test']);

    expect($results)->toHaveCount(1);
    expect($results[0]['available'])->toBeNull();
    expect($results[0]['error'])->toBeTrue();
    expect($results[0]['status'])->toBe('ERROR');
    expect($attempts)->toBe(3);
    Sleep::assertSleptTimes(2);
});

test('availability search logs failures and timings without leaking registrar credentials', function () {
    $registrar = flowRegistrar();
    flowTld('com');
    flowTld('net');
    flowFakeDomainApi([], ['logbrand.com', 'logbrand.net']);

    $events = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$events) {
        $events[] = ['level' => $event->level, 'message' => $event->message, 'context' => $event->context];
    });

    $results = app(RegistrarManager::class)->search('logbrand');

    expect($results)->toHaveCount(2);

    foreach ($results as $result) {
        expect($result['available'])->toBeNull();
        expect($result['error'])->toBeTrue();
    }

    $logged = json_encode($events);

    expect($logged)->toContain('Domain availability search completed');
    expect($logged)->toContain('duration_ms');
    expect($logged)->toContain('logbrand.com');
    expect($logged)->not->toContain($registrar->api_key);
    expect($logged)->not->toContain($registrar->username);
    expect($logged)->not->toContain('flow-secret-api-key');
});

test('namecheap availability search batches all domains into one request', function () {
    $registrar = Registrar::create([
        'name' => 'Namecheap Batch',
        'driver' => 'namecheap',
        'username' => 'nsuser',
        'api_key' => 'nc-secret-key',
        'sandbox' => true,
        'active' => true,
    ]);

    Http::fake([
        'api.sandbox.namecheap.com/*' => Http::response(
            '<?xml version="1.0"?><ApiResponse Status="OK"><CommandResponse>'
            .'<DomainCheckResult Domain="batch-one.com" Available="true" IsPremiumName="false"/>'
            .'<DomainCheckResult Domain="batch-one.net" Available="false" IsPremiumName="false"/>'
            .'</CommandResponse></ApiResponse>',
            200,
        ),
    ]);

    $results = app(RegistrarManager::class)->driver($registrar)->checkAvailabilityMany([
        'batch-one.com',
        'batch-one.net',
        'batch-one.com',
    ]);

    expect($results)->toHaveCount(2);
    expect($results[0]['available'])->toBeTrue();
    expect($results[1]['available'])->toBeFalse();

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['DomainList'] === 'batch-one.com,batch-one.net'
        && $request['ApiKey'] === 'nc-secret-key');
});

test('namecheap availability retries transient failures and returns every result', function () {
    $registrar = Registrar::create([
        'name' => 'Namecheap Retry',
        'driver' => 'namecheap',
        'username' => 'nsuser',
        'api_key' => 'nc-secret-key',
        'sandbox' => true,
        'active' => true,
    ]);

    $requests = 0;

    Http::fake(function () use (&$requests) {
        $requests++;

        if ($requests === 1) {
            return Http::response(
                '<ApiResponse Status="ERROR"><Errors><Error>Too many requests</Error></Errors></ApiResponse>',
                200,
            );
        }

        return Http::response(
            '<?xml version="1.0"?><ApiResponse Status="OK"><CommandResponse>'
            .'<DomainCheckResult Domain="retry-one.com" Available="true" IsPremiumName="false"/>'
            .'<DomainCheckResult Domain="retry-one.net" Available="false" IsPremiumName="false"/>'
            .'</CommandResponse></ApiResponse>',
            200,
        );
    });

    $results = app(RegistrarManager::class)->driver($registrar)->checkAvailabilityMany([
        'retry-one.com',
        'retry-one.net',
    ]);

    expect($results)->toHaveCount(2);
    expect($results[0]['available'])->toBeTrue();
    expect($results[1]['available'])->toBeFalse();
    expect($requests)->toBe(2);
    Sleep::assertSleptTimes(1);
});

test('namecheap batch retries missing domains without repeating resolved lookups', function () {
    $registrar = Registrar::create([
        'name' => 'Namecheap Partial',
        'driver' => 'namecheap',
        'username' => 'nsuser',
        'api_key' => 'nc-secret-key',
        'sandbox' => true,
        'active' => true,
    ]);

    Http::fake(function ($request) {
        $list = (string) ($request['DomainList'] ?? '');

        if ($list === 'partial-one.com,partial-one.net') {
            return Http::response(
                '<?xml version="1.0"?><ApiResponse Status="OK"><CommandResponse>'
                .'<DomainCheckResult Domain="partial-one.com" Available="true" IsPremiumName="false"/>'
                .'</CommandResponse></ApiResponse>',
                200,
            );
        }

        if ($list === 'partial-one.net') {
            return Http::response(
                '<?xml version="1.0"?><ApiResponse Status="OK"><CommandResponse>'
                .'<DomainCheckResult Domain="partial-one.net" Available="false" IsPremiumName="false"/>'
                .'</CommandResponse></ApiResponse>',
                200,
            );
        }

        return Http::response('Unexpected request', 500);
    });

    $results = app(RegistrarManager::class)->driver($registrar)->checkAvailabilityMany([
        'partial-one.com',
        'partial-one.net',
    ]);

    expect($results)->toHaveCount(2);
    expect($results[0]['available'])->toBeTrue();
    expect($results[1]['available'])->toBeFalse();

    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => $request['DomainList'] === 'partial-one.net');
    Sleep::assertSleptTimes(1);
});

test('namecheap does not mark malformed availability responses as taken', function () {
    $registrar = Registrar::create([
        'name' => 'Namecheap Malformed',
        'driver' => 'namecheap',
        'username' => 'nsuser',
        'api_key' => 'nc-secret-key',
        'sandbox' => true,
        'active' => true,
    ]);

    $requests = 0;

    Http::fake(function () use (&$requests) {
        $requests++;

        return Http::response(
            '<?xml version="1.0"?><ApiResponse Status="OK"><CommandResponse>'
            .'<DomainCheckResult Domain="weird.com" Available="unknown" IsPremiumName="false"/>'
            .'</CommandResponse></ApiResponse>',
            200,
        );
    });

    $result = app(RegistrarManager::class)->driver($registrar)->checkAvailability('weird.com');

    expect($result['available'])->toBeNull();
    expect($result['error'])->toBeTrue();
    expect($requests)->toBe(3);
    Sleep::assertSleptTimes(2);
});

test('namecheap availability search returns unknown results when the API fails', function () {
    $registrar = Registrar::create([
        'name' => 'Namecheap Failure',
        'driver' => 'namecheap',
        'username' => 'nsuser',
        'api_key' => 'nc-secret-key',
        'sandbox' => true,
        'active' => true,
    ]);

    Http::fake([
        'api.sandbox.namecheap.com/*' => Http::response(
            '<ApiResponse Status="ERROR"><Errors><Error>API key is invalid</Error></Errors></ApiResponse>',
            200,
        ),
    ]);

    $results = app(RegistrarManager::class)->driver($registrar)->checkAvailabilityMany(['x.com', 'x.net']);

    expect($results)->toHaveCount(2);

    foreach ($results as $result) {
        expect($result['available'])->toBeNull();
        expect($result['error'])->toBeTrue();
    }

    Http::assertSentCount(1);
});

test('guest domain checkout places an order and registers the domain after payment approval', function () {
    $registrar = flowRegistrar();
    $tld = flowTld('com');
    flowFakeDomainApi(['journeybrand.com' => 'AVAILABLE']);
    $email = 'ada.journey@example.test';

    $component = Livewire::test('pages::store.domain-checkout', ['domain' => 'JourneyBrand.com'])
        ->assertSet('domain', 'journeybrand.com')
        ->assertSet('available', true)
        ->assertSet('checked', true)
        ->assertSet('checkError', '')
        ->assertSee('journeybrand.com')
        ->assertSee('Place order');

    expect($component->get('price'))->toEqual($tld->retailPrice('register'));

    foreach (flowGuestData(['email' => $email]) as $key => $value) {
        $component->set($key, $value);
    }

    $component->call('placeOrder')
        ->assertHasNoErrors()
        ->assertRedirect()
        ->assertSet('orderPlaced', true);

    expect(Order::count())->toBe(1);
    expect(Invoice::count())->toBe(1);
    expect(Domain::count())->toBe(0);
    expect(Auth::check())->toBeTrue();

    $order = Order::with('items')->firstOrFail();
    $invoice = Invoice::firstOrFail();

    expect($order->items)->toHaveCount(1);
    expect($order->items[0]->type)->toBe('domain');
    expect($order->items[0]->domain)->toBe('journeybrand.com');
    expect($invoice->status)->toBe(Invoice::STATUS_UNPAID);
    expect($invoice->order_id)->toBe($order->id);

    // Registration only runs after payment is confirmed.
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/domains/register-with-contacts'));

    $payments = app(PaymentService::class);
    $payment = $payments->recordManual($invoice, (float) $invoice->balance(), 'TRF-JOURNEY-1');
    $payments->approve($payment);

    $domain = Domain::where('domain', 'journeybrand.com')->firstOrFail();

    expect($domain->status)->toBe('active');
    expect($domain->registrar_id)->toBe($registrar->id);
    expect($domain->amount)->toEqual($tld->retailPrice('register'));
    expect($domain->registration_date)->not->toBeNull();
    expect($domain->expiry_date->isFuture())->toBeTrue();
    expect(Order::firstOrFail()->status)->toBe(Order::STATUS_ACTIVE);
    expect(Invoice::firstOrFail()->status)->toBe(Invoice::STATUS_PAID);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/domains/register-with-contacts')
        && $request['domainName'] === 'journeybrand.com'
        && $request['period'] === 1
        && $request['nameServers'] === ['ns1.example.com', 'ns2.example.com']
        && $request['contacts'][0]['eMail'] === $email);
});

test('domain checkout blocks taken domains even when opened by direct URL', function () {
    flowRegistrar();
    flowTld('com');
    flowFakeDomainApi(['takenbrand.com' => 'NOTAVAILABLE']);

    $component = Livewire::test('pages::store.domain-checkout', ['domain' => 'takenbrand.com'])
        ->assertSet('available', false)
        ->assertSet('checkError', '')
        ->assertSee('already registered');

    foreach (flowGuestData(['email' => 'taken@example.test']) as $key => $value) {
        $component->set($key, $value);
    }

    $component->call('placeOrder')
        ->assertHasErrors(['domain'])
        ->assertSee('no longer available');

    expect(Order::count())->toBe(0);
    expect(Invoice::count())->toBe(0);
    expect(User::where('email', 'taken@example.test')->exists())->toBeFalse();

    Http::assertSentCount(2);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/domains/register-with-contacts'));
});

test('domain checkout blocks orders when the availability re-check fails', function () {
    flowRegistrar();
    flowTld('com');

    $calls = 0;
    Http::fake(function ($request) use (&$calls) {
        if (str_contains($request->url(), '/domains/search')) {
            $calls++;

            if ($calls >= 2) {
                return Http::response('Gateway timeout', 504);
            }

            return Http::response([
                'success' => true,
                'info' => [
                    'domainName' => (string) $request['domainName'],
                    'status' => 'AVAILABLE',
                    'isPremium' => false,
                    'isDocumentRequired' => false,
                ],
            ], 200);
        }

        return Http::response(['success' => true], 200);
    });

    $component = Livewire::test('pages::store.domain-checkout', ['domain' => 'recheckbrand.com'])
        ->assertSet('available', true);

    foreach (flowGuestData(['email' => 'recheck@example.test']) as $key => $value) {
        $component->set($key, $value);
    }

    $component->call('placeOrder')
        ->assertHasErrors(['domain'])
        ->assertSee('could not verify availability');

    expect(Order::count())->toBe(0);
    expect(Invoice::count())->toBe(0);
    expect(Domain::count())->toBe(0);
    expect(User::where('email', 'recheck@example.test')->exists())->toBeFalse();

    // One successful mount lookup plus three attempts during checkout.
    Http::assertSentCount(4);
    Sleep::assertSleptTimes(2);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/domains/register-with-contacts'));
});

test('domain checkout completes when a temporary availability failure recovers', function () {
    flowRegistrar();
    flowTld('com');

    $calls = 0;
    Http::fake(function ($request) use (&$calls) {
        if (str_contains($request->url(), '/domains/search')) {
            $calls++;

            if ($calls === 2) {
                return Http::response('Gateway timeout', 504);
            }

            return Http::response([
                'success' => true,
                'info' => [
                    'domainName' => (string) $request['domainName'],
                    'status' => 'AVAILABLE',
                    'isPremium' => false,
                    'isDocumentRequired' => false,
                ],
            ], 200);
        }

        return Http::response(['success' => true], 200);
    });

    $component = Livewire::test('pages::store.domain-checkout', ['domain' => 'retrycheckout.com'])
        ->assertSet('available', true);

    foreach (flowGuestData(['email' => 'retrycheckout@example.test']) as $key => $value) {
        $component->set($key, $value);
    }

    $component->call('placeOrder')
        ->assertHasNoErrors()
        ->assertRedirect();

    expect(Order::count())->toBe(1);
    expect(Invoice::count())->toBe(1);
    expect(Domain::count())->toBe(0);

    // Mount lookup, one failed re-check attempt, then the successful retry.
    Http::assertSentCount(3);
    Sleep::assertSleptTimes(1);
});

test('domain checkout rejects invalid domains and unknown extensions without calling the registrar', function () {
    flowRegistrar();
    Http::fake();

    Livewire::test('pages::store.domain-checkout', ['domain' => 'not a domain'])
        ->assertSet('available', null)
        ->assertSet('checkError', 'Enter a valid domain name, for example yourbrand.com.')
        ->assertSee('Enter a valid domain name');

    Livewire::test('pages::store.domain-checkout', ['domain' => 'brand.unknown'])
        ->assertSet('available', null)
        ->assertSet('checkError', 'Registration for .unknown is not available right now.');

    Http::assertNothingSent();
});

test('domain checkout validates registrant details before creating an order', function () {
    flowRegistrar();
    flowTld('com');
    flowFakeDomainApi(['validatebrand.com' => 'AVAILABLE']);

    $component = Livewire::test('pages::store.domain-checkout', ['domain' => 'validatebrand.com'])
        ->assertSet('available', true);

    $component->set('email', 'validate@example.test')
        ->call('placeOrder')
        ->assertHasErrors([
            'firstName', 'lastName', 'phone', 'address1', 'city', 'state', 'postcode', 'password', 'agree',
        ]);

    expect(Order::count())->toBe(0);
    expect(Invoice::count())->toBe(0);
    expect(User::where('email', 'validate@example.test')->exists())->toBeFalse();
    Http::assertSentCount(1);
});

test('domain checkout prevents duplicate order submissions', function () {
    flowRegistrar();
    flowTld('com');
    flowFakeDomainApi(['dupebrand.com' => 'AVAILABLE']);

    $component = Livewire::test('pages::store.domain-checkout', ['domain' => 'dupebrand.com'])
        ->assertSet('available', true);

    foreach (flowGuestData(['email' => 'dupe@example.test']) as $key => $value) {
        $component->set($key, $value);
    }

    $component->call('placeOrder')->assertHasNoErrors()->assertRedirect();
    $component->call('placeOrder')
        ->assertHasErrors(['domain'])
        ->assertSee('already been submitted');

    expect(Order::count())->toBe(1);
    expect(Invoice::count())->toBe(1);

    // Only the mount lookup and the single pre-order re-check ran.
    Http::assertSentCount(2);
});

test('domain checkout blocks a concurrent duplicate while the first checkout is processing', function () {
    flowRegistrar();
    flowTld('com');
    flowFakeDomainApi(['lockbrand.com' => 'AVAILABLE']);

    $email = 'lock@example.test';
    $lock = Cache::lock('domain-checkout:'.sha1($email.'|lockbrand.com'), 60);
    expect($lock->get())->toBeTrue();

    try {
        $component = Livewire::test('pages::store.domain-checkout', ['domain' => 'lockbrand.com'])
            ->assertSet('available', true);

        foreach (flowGuestData(['email' => $email]) as $key => $value) {
            $component->set($key, $value);
        }

        $component->call('placeOrder')
            ->assertHasErrors(['domain'])
            ->assertSee('already being processed');

        expect(Order::count())->toBe(0);
        expect(Invoice::count())->toBe(0);
        Http::assertSentCount(1);
    } finally {
        $lock->release();
    }
});

test('register domain job activates the domain after registrar success', function () {
    $registrar = flowRegistrar();
    $client = flowClient('job-success@example.test');
    $domain = flowDomain($client, $registrar, 'jobsuccess.com');

    Http::fake([
        '*/domains/register-with-contacts' => Http::response([
            'success' => true,
            'domainId' => '3c9a7e14-82b5-4d60-9f31-c7e8a05b6d42',
            'status' => 'Active',
            'expirationDate' => '2031-05-04T10:00:00',
        ], 200),
    ]);

    (new RegisterDomainJob($domain->id))->handle(app(RegistrarManager::class));
    // A duplicate job delivery must not bill a second registration.
    (new RegisterDomainJob($domain->id))->handle(app(RegistrarManager::class));

    $domain->refresh();

    expect($domain->status)->toBe('active');
    expect($domain->registration_date->format('Y-m-d'))->toBe(now()->format('Y-m-d'));
    expect($domain->expiry_date->format('Y-m-d'))->toBe('2031-05-04');
    expect($domain->notes)->toBeNull();

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['domainName'] === 'jobsuccess.com'
        && $request['contacts'][0]['eMail'] === 'job-success@example.test');
});

test('register domain job records registrar failures without activating or auto-retrying', function () {
    $registrar = flowRegistrar();
    $client = flowClient('job-fail@example.test');
    $domain = flowDomain($client, $registrar, 'jobfail.com');

    Http::fake([
        '*/domains/register-with-contacts' => Http::response([
            'success' => false,
            'error' => ['code' => 'Dna.DomainService:Deposit:10001', 'message' => 'Insufficient balance.'],
        ], 402),
    ]);

    $job = new RegisterDomainJob($domain->id);
    expect($job->tries)->toBe(1);

    expect(fn () => $job->handle(app(RegistrarManager::class)))
        ->toThrow(RuntimeException::class, 'Insufficient balance.');

    $domain->refresh();

    expect($domain->status)->toBe('pending');
    expect($domain->notes)->toContain('Registration error')->toContain('Insufficient balance');
    expect($domain->registration_date)->toBeNull();

    Http::assertSentCount(1);
});

test('register domain job flags ambiguous timeout outcomes for manual review', function () {
    $registrar = flowRegistrar();
    $client = flowClient('job-timeout@example.test');
    $domain = flowDomain($client, $registrar, 'jobtimeout.com');

    Http::fake([
        '*/domains/register-with-contacts' => Http::failedConnection(),
    ]);

    expect(fn () => (new RegisterDomainJob($domain->id))->handle(app(RegistrarManager::class)))
        ->toThrow(RuntimeException::class, 'Could not reach DomainNameAPI');

    $domain->refresh();

    expect($domain->status)->toBe('pending');
    expect($domain->notes)->toContain('outcome unknown')->toContain('check the registrar before retrying');

    Http::assertSentCount(1);
});

test('register domain job skips domains that are already active or being processed', function () {
    $registrar = flowRegistrar();
    $client = flowClient('job-skip@example.test');
    $domain = flowDomain($client, $registrar, 'jobskip.com');
    Http::fake();

    $domain->update(['status' => 'active']);
    (new RegisterDomainJob($domain->id))->handle(app(RegistrarManager::class));

    $domain->update(['status' => 'pending']);
    $lock = Cache::lock('domain-register:'.$domain->id, 60);
    expect($lock->get())->toBeTrue();

    try {
        (new RegisterDomainJob($domain->id))->handle(app(RegistrarManager::class));
    } finally {
        $lock->release();
    }

    expect($domain->fresh()->status)->toBe('pending');
    Http::assertNothingSent();
});

test('customer journey: storefront search leads to checkout, payment and activation', function () {
    $registrar = flowRegistrar();
    $tld = flowTld('com');
    flowFakeDomainApi(['journey-search.com' => 'AVAILABLE']);
    $email = 'journey.search@example.test';

    // 1. Storefront search finds the name and renders a checkout link.
    $search = Livewire::test('pages::store.domains')
        ->set('search', 'Journey-Search.com')
        ->call('searchDomain')
        ->assertHasNoErrors()
        ->assertSee('Available now');

    $checkoutUrl = route('store.domain-checkout', 'journey-search.com');
    $search->assertSeeHtml('href="'.$checkoutUrl.'"');

    // 2. Following the Register link opens domain checkout, not another search.
    $this->get($checkoutUrl)
        ->assertOk()
        ->assertSee('Domain checkout')
        ->assertSee('journey-search.com')
        ->assertSee('Place order');

    // 3. Guest completes registrant details and places the order.
    $component = Livewire::test('pages::store.domain-checkout', ['domain' => 'journey-search.com'])
        ->assertSet('available', true)
        ->assertSet('checked', true);

    foreach (flowGuestData(['email' => $email]) as $key => $value) {
        $component->set($key, $value);
    }

    $component->call('placeOrder')
        ->assertHasNoErrors()
        ->assertRedirect()
        ->assertSet('orderPlaced', true);

    expect(Order::count())->toBe(1);
    expect(Invoice::count())->toBe(1);
    expect(Domain::count())->toBe(0);

    $invoice = Invoice::firstOrFail();
    $user = User::where('email', $email)->firstOrFail();

    expect($user->hasVerifiedEmail())->toBeTrue();

    // The redirect target is the client invoice page and passes the verified middleware.
    $component->assertRedirect(route('portal.invoices.show', $invoice->id));
    $this->actingAs($user)
        ->get(route('portal.invoices.show', $invoice->id))
        ->assertOk();

    // 4. Payment approval creates the domain and registers it via the job.
    $payments = app(PaymentService::class);
    $payment = $payments->recordManual($invoice, (float) $invoice->balance(), 'TRF-JOURNEY-SEARCH');
    $payments->approve($payment);

    $domain = Domain::where('domain', 'journey-search.com')->firstOrFail();

    expect($domain->status)->toBe('active');
    expect($domain->registrar_id)->toBe($registrar->id);
    expect($domain->amount)->toEqual($tld->retailPrice('register'));
    expect(Order::firstOrFail()->status)->toBe(Order::STATUS_ACTIVE);
    expect(Invoice::firstOrFail()->status)->toBe(Invoice::STATUS_PAID);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/domains/register-with-contacts')
        && $request['domainName'] === 'journey-search.com'
        && $request['contacts'][0]['eMail'] === $email);
});
