<?php

namespace App\Services\Whm;

use App\Models\Server;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class WhmClient
{
    public function __construct(protected Server $server) {}

    public function baseUrl(): string
    {
        $scheme = $this->server->use_ssl ? 'https' : 'http';

        return sprintf('%s://%s:%d', $scheme, $this->server->hostname, $this->server->port);
    }

    protected function request(): PendingRequest
    {
        return Http::withHeaders([
            'Authorization' => 'whm '.$this->server->username.':'.$this->server->api_token,
        ])
            ->acceptJson()
            ->timeout(30)
            ->withOptions(['verify' => (bool) config('services.whm.verify_ssl', true)]);
    }

    /**
     * Call a WHM API1 function.
     *
     * @throws WhmException
     */
    public function call(string $function, array $params = []): array
    {
        try {
            $response = $this->request()->get($this->baseUrl().'/json-api/'.$function, array_merge([
                'api.version' => 1,
            ], $params));
        } catch (\Throwable $e) {
            Log::error('WHM request failed', ['server' => $this->server->id, 'function' => $function, 'error' => $e->getMessage()]);

            throw new WhmException("Unable to reach WHM server: {$e->getMessage()}", 0, $e);
        }

        if ($response->failed()) {
            Log::error('WHM HTTP error', ['server' => $this->server->id, 'function' => $function, 'status' => $response->status(), 'body' => $response->body()]);

            throw new WhmException("WHM returned HTTP {$response->status()}.");
        }

        $data = $response->json() ?? [];

        $result = $data['metadata']['result'] ?? 1;
        if ((int) $result !== 1) {
            $reason = $data['metadata']['reason'] ?? 'Unknown WHM error';
            Log::warning('WHM API error', ['server' => $this->server->id, 'function' => $function, 'reason' => $reason]);

            throw new WhmException($reason);
        }

        return $data;
    }

    public function testConnection(): bool
    {
        $this->call('version');
        $this->server->update(['status' => 'online', 'last_checked_at' => now()]);

        return true;
    }

    public function listAccounts(): array
    {
        $data = $this->call('listaccts');

        return $data['data']['acct'] ?? [];
    }

    public function listPackages(): array
    {
        $data = $this->call('listpkgs');

        return $data['data']['pkg'] ?? [];
    }

    public function createAccount(array $params): array
    {
        $required = ['username', 'domain', 'password'];
        foreach ($required as $key) {
            if (empty($params[$key])) {
                throw new WhmException("Missing required WHM parameter: {$key}");
            }
        }

        return $this->call('createacct', $params);
    }

    public function suspendAccount(string $username, string $reason = 'Suspended by WEDO'): array
    {
        return $this->call('suspendacct', ['user' => $username, 'reason' => $reason]);
    }

    public function unsuspendAccount(string $username): array
    {
        return $this->call('unsuspendacct', ['user' => $username]);
    }

    public function terminateAccount(string $username): array
    {
        return $this->call('removeacct', ['user' => $username]);
    }

    public function changePackage(string $username, string $package): array
    {
        return $this->call('changepackage', ['user' => $username, 'pkg' => $package]);
    }

    public function accountSummary(string $username): array
    {
        $data = $this->call('accountsummary', ['user' => $username]);

        return $data['data']['acct'][0] ?? [];
    }
}
