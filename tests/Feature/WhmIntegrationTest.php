<?php

use App\Jobs\ProvisionServiceJob;
use App\Models\Client;
use App\Models\Product;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Services\Whm\WhmClient;
use App\Services\Whm\WhmException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function whmServer(array $overrides = []): Server
{
    return Server::create(array_merge([
        'name' => 'WHM Test Node',
        'hostname' => 'whm.example.com',
        'port' => 2087,
        'username' => 'root',
        'api_token' => 'TOKEN-123',
        'use_ssl' => true,
        'verify_ssl' => true,
        'active' => true,
    ], $overrides));
}

function whmAdmin(): User
{
    return User::create([
        'name' => 'WHM Admin',
        'email' => 'whm-admin-'.uniqid().'@example.test',
        'password' => 'password',
        'role' => User::ROLE_ADMIN,
        'is_active' => true,
        'email_verified_at' => now(),
    ]);
}

test('whm client builds endpoints from pasted URLs and normalizes schemes and ports', function () {
    $server = whmServer(['hostname' => 'https://whm.example.com:2087/']);

    expect((new WhmClient($server))->baseUrl())->toBe('https://whm.example.com:2087');

    $server->update(['hostname' => 'http://whm.example.com:2086', 'use_ssl' => true]);

    expect((new WhmClient($server))->baseUrl())->toBe('http://whm.example.com:2086');

    $server->update(['hostname' => 'whm.example.com', 'use_ssl' => false, 'port' => 2087]);

    expect((new WhmClient($server))->baseUrl())->toBe('http://whm.example.com:2086');
});

test('whm client sends the API token authorization header to the json api', function () {
    Http::fake([
        'https://whm.example.com:2087/json-api/version*' => Http::response([
            'metadata' => ['result' => 1, 'version' => 1, 'command' => 'version'],
            'data' => ['version' => '11.140.0.5'],
        ]),
    ]);

    $client = new WhmClient(whmServer());

    expect($client->serverVersion())->toBe('11.140.0.5');

    Http::assertSent(function ($request) {
        return str_starts_with($request->url(), 'https://whm.example.com:2087/json-api/version')
            && str_contains($request->url(), 'api.version=1')
            && $request->hasHeader('Authorization', 'whm root:TOKEN-123')
            && $request->hasHeader('Accept', 'application/json');
    });
});

test('whm test connection validates credentials and marks the server online', function () {
    Http::fake([
        'https://whm.example.com:2087/json-api/version*' => Http::response([
            'metadata' => ['result' => 1],
            'data' => ['version' => '11.140.0.5'],
        ]),
    ]);

    $server = whmServer();

    expect((new WhmClient($server))->testConnection())->toBeTrue();

    $server->refresh();
    expect($server->status)->toBe('online');
    expect($server->last_checked_at)->not->toBeNull();
});

test('whm client surfaces credential failures clearly', function () {
    Http::fake([
        'https://whm.example.com:2087/json-api/*' => Http::response(['error' => 'Unauthorized'], 401),
    ]);

    expect(fn () => (new WhmClient(whmServer()))->serverVersion())
        ->toThrow(WhmException::class, 'WHM rejected the API credentials (HTTP 401)');
});

test('whm client surfaces API metadata errors', function () {
    Http::fake([
        'https://whm.example.com:2087/json-api/version*' => Http::response([
            'metadata' => ['result' => 0, 'reason' => 'Access denied: invalid token'],
        ]),
    ]);

    expect(fn () => (new WhmClient(whmServer()))->serverVersion())
        ->toThrow(WhmException::class, 'Access denied: invalid token');
});

test('whm client rejects non json responses instead of treating them as success', function () {
    Http::fake([
        'https://whm.example.com:2087/json-api/version*' => Http::response('<html><body>Login</body></html>', 200, [
            'Content-Type' => 'text/html',
        ]),
    ]);

    expect(fn () => (new WhmClient(whmServer()))->serverVersion())
        ->toThrow(WhmException::class, 'non-JSON response');
});

test('whm client sends the hosting plan using the current plan parameter', function () {
    Http::fake([
        'https://whm.example.com:2087/json-api/createacct*' => Http::response([
            'metadata' => ['result' => 1],
            'data' => ['package' => 'business'],
        ]),
    ]);

    (new WhmClient(whmServer()))->createAccount([
        'username' => 'acme',
        'domain' => 'acme.com',
        'password' => 'secret-pass',
        'pkgname' => 'business',
        'contactemail' => 'owner@acme.com',
    ]);

    Http::assertSent(function ($request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return str_contains($request->url(), '/json-api/createacct')
            && ($query['plan'] ?? null) === 'business'
            && ! array_key_exists('pkgname', $query)
            && ($query['username'] ?? null) === 'acme'
            && ($query['domain'] ?? null) === 'acme.com';
    });
});

test('whm client uses the username parameter when removing an account', function () {
    Http::fake([
        'https://whm.example.com:2087/json-api/removeacct*' => Http::response([
            'metadata' => ['result' => 1],
        ]),
    ]);

    (new WhmClient(whmServer()))->terminateAccount('acme');

    Http::assertSent(function ($request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return str_contains($request->url(), '/json-api/removeacct')
            && ($query['username'] ?? null) === 'acme';
    });
});

test('whm account summary returns the first account row', function () {
    Http::fake([
        'https://whm.example.com:2087/json-api/accountsummary*' => Http::response([
            'metadata' => ['result' => 1],
            'data' => [
                'acct' => [
                    ['user' => 'acme', 'domain' => 'acme.com', 'diskused' => '120M'],
                ],
            ],
        ]),
    ]);

    $summary = (new WhmClient(whmServer()))->accountSummary('acme');

    expect($summary['user'])->toBe('acme');
    expect($summary['domain'])->toBe('acme.com');
});

test('admin can save a pasted WHM URL, store a verify ssl choice and test the connection', function () {
    Http::fake([
        'https://whm.example.com:2087/json-api/version*' => Http::response([
            'metadata' => ['result' => 1],
            'data' => ['version' => '11.140.0.5'],
        ]),
    ]);

    $admin = whmAdmin();

    Livewire::actingAs($admin)
        ->test('pages::admin.servers')
        ->call('openCreate')
        ->set('name', 'Lagos WHM')
        ->set('hostname', 'https://whm.example.com:2087/')
        ->set('username', 'root')
        ->set('apiToken', '  TOKEN-123  ')
        ->set('verifySsl', false)
        ->call('save', true)
        ->assertHasNoErrors()
        ->assertSet('showModal', false)
        ->assertSee('WHM connection successful');

    $server = Server::where('name', 'Lagos WHM')->firstOrFail();

    expect($server->hostname)->toBe('whm.example.com');
    expect($server->port)->toBe(2087);
    expect($server->use_ssl)->toBeTrue();
    expect($server->verify_ssl)->toBeFalse();
    expect($server->api_token)->toBe('TOKEN-123');
    expect($server->status)->toBe('online');

    $raw = DB::table('servers')->where('id', $server->id)->first();
    expect($raw->api_token)->not->toContain('TOKEN-123');
});

test('admin connection test reports WHM failures and marks the server offline', function () {
    Http::fake([
        'https://whm.example.com:2087/json-api/version*' => Http::response(['error' => 'Unauthorized'], 401),
    ]);

    $admin = whmAdmin();
    $server = whmServer(['status' => 'online']);

    Livewire::actingAs($admin)
        ->test('pages::admin.servers')
        ->call('testConnection', $server->id)
        ->assertSee('Connection failed');

    expect($server->refresh()->status)->toBe('offline');
});

test('provision service job creates a WHM account with the product package as plan', function () {
    Http::fake([
        'https://whm.example.com:2087/json-api/createacct*' => Http::response([
            'metadata' => ['result' => 1],
            'data' => ['package' => 'business'],
        ]),
    ]);

    $server = whmServer();
    $client = Client::create([
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'email' => 'ada@example.test',
        'currency' => 'NGN',
        'status' => 'active',
    ]);
    $product = Product::create([
        'name' => 'Business Hosting',
        'slug' => 'business-hosting-'.uniqid(),
        'type' => 'hosting',
        'server_id' => $server->id,
        'whm_package' => 'business',
        'billing_cycle' => 'monthly',
        'price' => 5000,
        'active' => true,
    ]);
    $service = Service::create([
        'client_id' => $client->id,
        'product_id' => $product->id,
        'server_id' => $server->id,
        'domain' => 'ada.example.test',
        'username' => 'adalovel',
        'password' => 'secret-pass',
        'status' => Service::STATUS_PENDING,
        'billing_cycle' => 'monthly',
        'amount' => 5000,
    ]);

    (new ProvisionServiceJob($service->id))->handle();

    $service->refresh();
    expect($service->status)->toBe(Service::STATUS_ACTIVE);
    expect($service->whm_account)->toBe('adalovel');

    Http::assertSent(function ($request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return str_contains($request->url(), '/json-api/createacct')
            && ($query['plan'] ?? null) === 'business'
            && ! array_key_exists('pkgname', $query)
            && ($query['username'] ?? null) === 'adalovel'
            && ($query['domain'] ?? null) === 'ada.example.test'
            && ($query['contactemail'] ?? null) === 'ada@example.test'
            && ! array_key_exists('cpmod', $query);
    });
});
