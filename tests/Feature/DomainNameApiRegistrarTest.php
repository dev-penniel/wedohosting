<?php

use App\Models\Registrar;
use App\Models\User;
use App\Services\Registrar\DomainNameApiRegistrar;
use App\Services\Registrar\RegistrarManager;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed();
});

function dnaRegistrar(array $overrides = []): Registrar
{
    return Registrar::create(array_merge([
        'name' => 'DNA Test '.uniqid(),
        'driver' => 'domainnameapi',
        'username' => '7f3c1a28-9e4b-4c51-b1d2-0a6e5f8c3d94',
        'api_key' => '8f2c41d7a9e5b3104c6f8a2d9b7e1c35',
        'sandbox' => true,
        'active' => true,
        'default_margin' => 20,
        'nameservers' => ['ns1.example.com', 'ns2.example.com'],
    ], $overrides));
}

function dnaAdmin(): User
{
    return User::create([
        'name' => 'DNA Admin',
        'email' => 'dna-admin@example.test',
        'password' => 'password',
        'role' => User::ROLE_ADMIN,
        'is_active' => true,
        'email_verified_at' => now(),
    ]);
}

test('registrar manager resolves the domainnameapi driver', function () {
    $registrar = dnaRegistrar();

    expect(app(RegistrarManager::class)->driver($registrar))->toBeInstanceOf(DomainNameApiRegistrar::class);
});

test('availability checks disable application-level timeouts while retry attempts stay configurable', function () {
    expect(config('services.domain_registrar'))
        ->not->toHaveKeys(['availability_timeout', 'availability_connect_timeout']);
    expect((int) config('services.domain_registrar.availability_attempts'))->toBe(3);

    config(['services.domain_registrar.availability_attempts' => 4]);

    $driver = app(RegistrarManager::class)->driver(dnaRegistrar());
    $options = new ReflectionProperty(PendingRequest::class, 'options');
    $options->setAccessible(true);

    $availabilityClient = new ReflectionMethod($driver, 'availabilityClient');
    $availabilityClient->setAccessible(true);
    $availabilityOptions = $options->getValue($availabilityClient->invoke($driver));

    expect($availabilityOptions['timeout'])->toBe(0);
    expect($availabilityOptions['connect_timeout'])->toBe(0);

    // Writes keep bounded timeouts; only read-only availability checks are unlimited.
    $writeClient = new ReflectionMethod($driver, 'client');
    $writeClient->setAccessible(true);
    $writeOptions = $options->getValue($writeClient->invoke($driver));

    expect($writeOptions['timeout'])->toBe(30);
    expect($writeOptions['connect_timeout'])->toBe(10);

    $namecheap = app(RegistrarManager::class)->driver(Registrar::create([
        'name' => 'Namecheap Timeout Check',
        'driver' => 'namecheap',
        'username' => 'nsuser',
        'api_key' => 'nc-secret-key',
        'sandbox' => true,
        'active' => true,
    ]));

    $http = new ReflectionMethod($namecheap, 'http');
    $http->setAccessible(true);
    $ncAvailability = $options->getValue($http->invoke($namecheap, true));
    $ncWrite = $options->getValue($http->invoke($namecheap, false));

    expect($ncAvailability['timeout'])->toBe(0);
    expect($ncAvailability['connect_timeout'])->toBe(0);
    expect($ncWrite['timeout'])->toBe(30);
    expect($ncWrite['connect_timeout'])->toBe(10);

    $attempts = new ReflectionMethod($driver, 'availabilityAttempts');
    $attempts->setAccessible(true);

    expect($attempts->invoke($driver))->toBe(4);
});

test('admin can configure a domainnameapi registrar with encrypted credentials', function () {
    $admin = dnaAdmin();

    Livewire::actingAs($admin)
        ->test('pages::admin.registrars')
        ->call('openCreate')
        ->set('name', 'DNA Live')
        ->set('driver', 'domainnameapi')
        ->set('username', '7f3c1a28-9e4b-4c51-b1d2-0a6e5f8c3d94')
        ->set('apiKey', 'live-secret-key-123')
        ->set('nameservers', "ns1.wedo.example\nns2.wedo.example, ns3.wedo.example")
        ->set('sandbox', false)
        ->call('save')
        ->assertHasNoErrors();

    $registrar = Registrar::where('name', 'DNA Live')->firstOrFail();

    expect($registrar->driver)->toBe('domainnameapi');
    expect($registrar->driverLabel())->toBe('DomainNameAPI');
    expect($registrar->api_key)->toBe('live-secret-key-123');
    expect($registrar->sandbox)->toBeFalse();
    expect($registrar->nameservers)->toBe(['ns1.wedo.example', 'ns2.wedo.example', 'ns3.wedo.example']);

    $raw = DB::table('registrars')->where('id', $registrar->id)->first();
    expect($raw->api_key)->not->toContain('live-secret-key-123');

    // Editing keeps existing credentials when the secret fields are left blank.
    Livewire::actingAs($admin)
        ->test('pages::admin.registrars')
        ->call('openEdit', $registrar->id)
        ->assertSet('driver', 'domainnameapi')
        ->assertSet('username', '7f3c1a28-9e4b-4c51-b1d2-0a6e5f8c3d94')
        ->set('name', 'DNA Live Renamed')
        ->call('save')
        ->assertHasNoErrors();

    $registrar->refresh();
    expect($registrar->name)->toBe('DNA Live Renamed');
    expect($registrar->api_key)->toBe('live-secret-key-123');
    expect($registrar->nameservers)->toBe(['ns1.wedo.example', 'ns2.wedo.example', 'ns3.wedo.example']);
});

test('admin registrar form requires domainnameapi credentials and name servers', function () {
    $admin = dnaAdmin();

    Livewire::actingAs($admin)
        ->test('pages::admin.registrars')
        ->call('openCreate')
        ->set('name', 'DNA Missing')
        ->set('driver', 'domainnameapi')
        ->call('save')
        ->assertHasErrors(['username', 'apiKey', 'nameservers']);
});

test('domainnameapi availability check uses documented endpoint and headers', function () {
    Http::fake([
        '*/domains/search' => Http::response([
            'success' => true,
            'code' => '1000',
            'reason' => null,
            'info' => [
                'domainName' => 'apiname.com',
                'status' => 'AVAILABLE',
                'reason' => null,
                'isPremium' => false,
                'isDocumentRequired' => false,
                'price' => 11.4,
                'currency' => 'USD',
                'period' => 1,
            ],
        ], 200),
    ]);

    $result = app(RegistrarManager::class)->driver(dnaRegistrar())->checkAvailability('apiname.com');

    expect($result['available'])->toBeTrue();
    expect($result['premium'])->toBeFalse();
    expect($result['price'])->toBe(11.4);
    expect($result['currency'])->toBe('USD');

    Http::assertSent(function ($request) {
        return $request->method() === 'POST'
            && $request->url() === 'https://ote.domainresellerapi.com/api/v1/domains/search'
            && $request->hasHeader('X-API-KEY', '8f2c41d7a9e5b3104c6f8a2d9b7e1c35')
            && $request->hasHeader('__reseller', '7f3c1a28-9e4b-4c51-b1d2-0a6e5f8c3d94')
            && $request->hasHeader('X-Correlation-ID')
            && $request['domainName'] === 'apiname.com';
    });
});

test('domainnameapi availability reports taken domains', function () {
    Http::fake([
        '*/domains/search' => Http::response([
            'success' => true,
            'code' => '2302',
            'reason' => 'Domain exists',
            'info' => [
                'domainName' => 'taken.com',
                'status' => 'NOTAVAILABLE',
                'reason' => 'Domain exists',
                'isPremium' => false,
                'isDocumentRequired' => false,
                'price' => 11.4,
                'currency' => 'USD',
            ],
        ], 200),
    ]);

    $result = app(RegistrarManager::class)->driver(dnaRegistrar())->checkAvailability('taken.com');

    expect($result['available'])->toBeFalse();
    expect($result['message'])->toBe('Domain exists');
});

test('domainnameapi registers a domain with contacts and configured name servers', function () {
    Http::fake([
        '*/domains/register-with-contacts' => Http::response([
            'success' => true,
            'message' => 'Domain registration successful',
            'domainId' => '3c9a7e14-82b5-4d60-9f31-c7e8a05b6d42',
            'status' => 'Active',
            'expirationDate' => '2029-10-30T12:04:17',
        ], 200),
    ]);

    $result = app(RegistrarManager::class)->driver(dnaRegistrar())->register('apiname.com', 2, [
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'email' => 'ada@example.com',
        'address1' => '12 Analytical Engine Way',
        'city' => 'Lagos',
        'state' => 'Lagos',
        'postcode' => '100001',
        'country' => 'NG',
        'phone' => '+2348012345678',
    ]);

    expect($result['success'])->toBeTrue();
    expect($result['domain_id'])->toBe('3c9a7e14-82b5-4d60-9f31-c7e8a05b6d42');
    expect($result['status'])->toBe('Active');
    expect($result['expires_at']->format('Y-m-d'))->toBe('2029-10-30');

    Http::assertSent(function ($request) {
        $contact = $request['contacts'][0] ?? [];

        return $request->method() === 'POST'
            && str_contains($request->url(), '/domains/register-with-contacts')
            && $request['domainName'] === 'apiname.com'
            && $request['period'] === 2
            && $request['nameServers'] === ['ns1.example.com', 'ns2.example.com']
            && $contact['contactType'] === 'Registrant'
            && $contact['firstName'] === 'Ada'
            && $contact['lastName'] === 'Lovelace'
            && $contact['eMail'] === 'ada@example.com'
            && $contact['country'] === 'NG'
            && $contact['phoneCountryCode'] === '234'
            && $contact['phone'] === '8012345678';
    });
});

test('domainnameapi registration requires configured name servers', function () {
    Http::fake();
    $registrar = dnaRegistrar(['nameservers' => []]);

    expect(fn () => app(RegistrarManager::class)->driver($registrar)->register('apiname.com', 1))
        ->toThrow(RuntimeException::class, 'name server');

    Http::assertNothingSent();
});

test('domainnameapi renews and transfers domains using documented endpoints', function () {
    Http::fake([
        '*/domains/renew' => Http::response([
            'success' => true,
            'message' => 'Domain renewal successful',
            'domainId' => '3c9a7e14-82b5-4d60-9f31-c7e8a05b6d42',
            'status' => 'Active',
            'expirationDate' => '2030-10-30T12:04:17',
        ], 200),
        '*/domains/transfer' => Http::response([
            'success' => true,
            'message' => 'Domain transfer completed successfully',
            'domainId' => '9b1e4f73-2c58-4a06-8d94-5f2a7c3e1b80',
            'status' => 'pending',
            'expirationDate' => '2027-06-14T09:31:02',
        ], 200),
    ]);

    $driver = app(RegistrarManager::class)->driver(dnaRegistrar());

    $renew = $driver->renew('apiname.com', 2);
    expect($renew['success'])->toBeTrue();
    expect($renew['expires_at']->format('Y-m-d'))->toBe('2030-10-30');

    $transfer = $driver->transfer('apiname.com', 'aB3!xY9-kL2pQ7');
    expect($transfer['success'])->toBeTrue();
    expect($transfer['status'])->toBe('pending');

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/domains/renew')
        && $request['domainName'] === 'apiname.com'
        && $request['period'] === 2);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/domains/transfer')
        && $request['domainName'] === 'apiname.com'
        && $request['authCode'] === 'aB3!xY9-kL2pQ7'
        && $request['period'] === 1);
});

test('domainnameapi reads zone record sets and flattens them', function () {
    Http::fake([
        '*/domains/zones*' => Http::response([
            [
                'name' => 'apiname.com.',
                'type' => 'SOA',
                'ttl' => 3600,
                'records' => [['content' => 'tr.apiname.com. hostmaster.apiname.com. 1 2 3 4 5', 'disabled' => false]],
            ],
            [
                'name' => 'apiname.com.',
                'type' => 'A',
                'ttl' => 3600,
                'records' => [['content' => '203.0.113.10', 'disabled' => false]],
            ],
            [
                'name' => 'www.apiname.com.',
                'type' => 'CNAME',
                'ttl' => 600,
                'records' => [['content' => 'apiname.com.', 'disabled' => false]],
            ],
            [
                'name' => 'apiname.com.',
                'type' => 'MX',
                'ttl' => 3600,
                'records' => [['content' => '10 mail1.apiname.com.', 'disabled' => false]],
            ],
        ], 200),
    ]);

    $records = app(RegistrarManager::class)->driver(dnaRegistrar())->getDns('apiname.com');

    expect($records)->toHaveCount(3);
    expect($records[0])->toMatchArray(['type' => 'A', 'name' => '@', 'value' => '203.0.113.10', 'ttl' => 3600]);
    expect($records[1])->toMatchArray(['type' => 'CNAME', 'name' => 'www', 'value' => 'apiname.com.', 'ttl' => 600]);
    expect($records[2])->toMatchArray(['type' => 'MX', 'name' => '@', 'value' => '10 mail1.apiname.com.', 'priority' => 10]);
});

test('domainnameapi saves zone changes with upsert and delete calls', function () {
    Http::fake(function ($request) {
        if ($request->method() === 'GET') {
            return Http::response([
                ['name' => 'apiname.com.', 'type' => 'SOA', 'ttl' => 3600, 'records' => [['content' => 'soa']]],
                ['name' => 'www.apiname.com.', 'type' => 'A', 'ttl' => 3600, 'records' => [['content' => '1.1.1.1']]],
                ['name' => 'old.apiname.com.', 'type' => 'A', 'ttl' => 3600, 'records' => [['content' => '2.2.2.2']]],
            ], 200);
        }

        return Http::response(null, 204);
    });

    $result = app(RegistrarManager::class)->driver(dnaRegistrar())->setDns('apiname.com', [
        ['type' => 'A', 'name' => 'www', 'value' => '3.3.3.3', 'ttl' => 300],
        ['type' => 'A', 'name' => '@', 'value' => '4.4.4.4', 'ttl' => 3600],
        ['type' => 'MX', 'name' => '@', 'value' => 'mail.apiname.com', 'ttl' => 3600],
    ]);

    expect($result['success'])->toBeTrue();

    Http::assertSent(fn ($request) => $request->method() === 'PUT'
        && str_contains($request->url(), '/domains/zones?domainName=apiname.com&recordName=www')
        && $request['zoneStruct']['type'] === 'A'
        && $request['zoneStruct']['ttl'] === 300
        && $request['zoneStruct']['contents'] === ['3.3.3.3']);

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && str_contains($request->url(), '/domains/zones?domainName=apiname.com')
        && $request['zoneStruct']['name'] === '@'
        && $request['zoneStruct']['type'] === 'MX'
        && $request['zoneStruct']['contents'] === ['10 mail.apiname.com']);

    Http::assertSent(fn ($request) => $request->method() === 'DELETE'
        && str_contains($request->url(), '/domains/zones?domainName=apiname.com')
        && $request['name'] === 'old.apiname.com'
        && $request['recordType'] === 'A'
        && $request['record'] === '2.2.2.2');
});

test('domainnameapi surfaces api errors and authentication failures', function () {
    Http::fake([
        '*/domains/register-with-contacts' => Http::response([
            'success' => false,
            'error' => [
                'code' => 'Dna.DomainService:Deposit:10001',
                'message' => 'Insufficient balance.',
                'details' => ['Required' => 11.4],
            ],
        ], 402),
    ]);

    expect(fn () => app(RegistrarManager::class)->driver(dnaRegistrar())->register('apiname.com', 1))
        ->toThrow(RuntimeException::class, 'Dna.DomainService:Deposit:10001: Insufficient balance.');
});

test('domainnameapi surfaces plain text authentication failures', function () {
    Http::fake([
        '*/resellers/me' => Http::response('Unauthorized! Invalid API Key.', 401),
    ]);

    expect(fn () => app(RegistrarManager::class)->driver(dnaRegistrar())->testConnection())
        ->toThrow(RuntimeException::class, 'Unauthorized! Invalid API Key.');
});

test('domainnameapi test connection calls resellers me on live or test endpoint', function () {
    Http::fake([
        '*/resellers/me' => Http::response([
            'id' => '7f3c1a28-9e4b-4c51-b1d2-0a6e5f8c3d94',
            'companyName' => 'WEDO Hosting',
            'isBalanceSuspended' => false,
        ], 200),
    ]);

    expect(app(RegistrarManager::class)->driver(dnaRegistrar(['sandbox' => false]))->testConnection())->toBeTrue();
    expect(app(RegistrarManager::class)->driver(dnaRegistrar())->testConnection())->toBeTrue();

    Http::assertSent(fn ($request) => $request->url() === 'https://api.domainresellerapi.com/api/v1/resellers/me');
    Http::assertSent(fn ($request) => $request->url() === 'https://ote.domainresellerapi.com/api/v1/resellers/me');
});

test('domainnameapi test connection reports a suspended reseller account', function () {
    Http::fake([
        '*/resellers/me' => Http::response([
            'id' => '7f3c1a28-9e4b-4c51-b1d2-0a6e5f8c3d94',
            'isBalanceSuspended' => true,
        ], 200),
    ]);

    expect(fn () => app(RegistrarManager::class)->driver(dnaRegistrar())->testConnection())
        ->toThrow(RuntimeException::class, 'suspended');
});

test('domainnameapi sync info exposes expiration alias for admin sync', function () {
    Http::fake([
        '*/domains/info*' => Http::response([
            'domainName' => 'apiname.com',
            'status' => 'Active',
            'expirationDate' => '2027-10-30T12:04:17',
            'lockStatus' => true,
        ], 200),
    ]);

    $info = app(RegistrarManager::class)->driver(dnaRegistrar())->getInfo('apiname.com');

    expect($info['expiry_date'])->toBe('2027-10-30T12:04:17');
    expect($info['status'])->toBe('Active');

    Http::assertSent(fn ($request) => $request->method() === 'GET'
        && str_contains($request->url(), '/domains/info?domainName=apiname.com'));
});
