<?php

namespace App\Services\Whm;

use App\Models\Server;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhmClient
{
    public function __construct(protected Server $server) {}

    /**
     * Parse a hostname/URL entered by an admin into host, optional port and scheme.
     *
     * Accepts values copied from the browser such as "https://whm.example.com:2087".
     *
     * @return array{hostname: string, port: int|null, secure: bool|null}
     */
    public static function parseHostname(string $input): array
    {
        $input = trim($input);

        if ($input === '') {
            return ['hostname' => '', 'port' => null, 'secure' => null];
        }

        $hasScheme = (bool) preg_match('#^https?://#i', $input);
        $candidate = $hasScheme ? $input : 'https://'.$input;
        $parts = parse_url($candidate);

        if ($parts === false || empty($parts['host'])) {
            return [
                'hostname' => preg_replace('#^https?://#i', '', rtrim($input, '/')) ?? $input,
                'port' => null,
                'secure' => null,
            ];
        }

        return [
            'hostname' => $parts['host'],
            'port' => isset($parts['port']) ? (int) $parts['port'] : null,
            'secure' => ($hasScheme && isset($parts['scheme'])) ? strtolower($parts['scheme']) === 'https' : null,
        ];
    }

    public function baseUrl(): string
    {
        $parsed = static::parseHostname((string) $this->server->hostname);
        $host = $parsed['hostname'] ?: trim((string) $this->server->hostname);
        $port = $parsed['port'] ?: (int) ($this->server->port ?: 0);
        $useSsl = $parsed['secure'] ?? (bool) $this->server->use_ssl;

        if ($useSsl && $port === 0) {
            $port = 2087;
        } elseif (! $useSsl && ($port === 0 || $port === 2087)) {
            $port = 2086;
        }

        if (str_contains($host, ':') && ! str_starts_with($host, '[')) {
            $host = '['.$host.']';
        }

        $scheme = $useSsl ? 'https' : 'http';

        return sprintf('%s://%s:%d', $scheme, $host, $port);
    }

    protected function verifySsl(): bool
    {
        return (bool) config('services.whm.verify_ssl', true)
            && (bool) ($this->server->verify_ssl ?? true);
    }

    protected function request(): PendingRequest
    {
        // WHM API tokens are sent as "Authorization: whm <user>:<token>" and
        // must only ever be used over HTTPS on port 2087 (or port 443 via a
        // service subdomain). See cPanel's API token authentication guide.
        $authorization = 'whm '.trim((string) $this->server->username).':'.trim((string) $this->server->api_token);

        return Http::withHeaders([
            'Authorization' => $authorization,
        ])
            ->acceptJson()
            ->timeout((int) config('services.whm.timeout', 30))
            ->connectTimeout((int) config('services.whm.connect_timeout', 10))
            ->withOptions(['verify' => $this->verifySsl()]);
    }

    /**
     * Call a WHM API 1 function.
     *
     * @throws WhmException
     */
    public function call(string $function, array $params = []): array
    {
        if (trim((string) $this->server->hostname) === '') {
            throw new WhmException('WHM server hostname is not configured.');
        }

        if (trim((string) $this->server->username) === '' || trim((string) $this->server->api_token) === '') {
            throw new WhmException('WHM API credentials are missing. Add the API username and token for this server.');
        }

        try {
            $response = $this->request()->get($this->baseUrl().'/json-api/'.$function, array_merge([
                'api.version' => 1,
            ], $params));
        } catch (ConnectionException $e) {
            $message = $this->connectionErrorMessage($e);

            Log::error('WHM request failed', [
                'server' => $this->server->id,
                'endpoint' => $this->baseUrl(),
                'function' => $function,
                'error' => $e->getMessage(),
            ]);

            throw new WhmException($message, 0, $e);
        } catch (\Throwable $e) {
            Log::error('WHM request failed', [
                'server' => $this->server->id,
                'function' => $function,
                'error' => $e->getMessage(),
            ]);

            throw new WhmException("Unable to reach WHM server: {$e->getMessage()}", 0, $e);
        }

        $data = $response->json();
        $reason = is_array($data) ? ($data['metadata']['reason'] ?? null) : null;

        if ($response->failed()) {
            $status = $response->status();
            Log::error('WHM HTTP error', [
                'server' => $this->server->id,
                'function' => $function,
                'status' => $status,
                'body' => mb_substr(trim($response->body()), 0, 500),
            ]);

            $message = match (true) {
                $status === 401, $status === 403 => "WHM rejected the API credentials (HTTP {$status}). Check the API username and token, and confirm the token has not expired or been revoked.",
                $status === 404 => 'WHM returned HTTP 404. Check the hostname, port (2087 for HTTPS or 2086 for HTTP), and that this server runs cPanel & WHM.',
                default => "WHM returned HTTP {$status}".($reason ? ": {$reason}" : '.'),
            };

            throw new WhmException($message);
        }

        if (! is_array($data) || ! isset($data['metadata']) || ! is_array($data['metadata'])) {
            Log::warning('WHM returned a non-JSON response', [
                'server' => $this->server->id,
                'function' => $function,
                'status' => $response->status(),
                'body' => mb_substr(trim($response->body()), 0, 500),
            ]);

            throw new WhmException('WHM returned an unexpected non-JSON response. Check the hostname and port (2087 for HTTPS, 2086 for HTTP).');
        }

        if ((int) ($data['metadata']['result'] ?? 0) !== 1) {
            $reason = (string) ($data['metadata']['reason'] ?? 'Unknown WHM error');
            Log::warning('WHM API error', ['server' => $this->server->id, 'function' => $function, 'reason' => $reason]);

            throw new WhmException($reason);
        }

        return $data;
    }

    protected function connectionErrorMessage(ConnectionException $e): string
    {
        $message = $e->getMessage();
        $lower = strtolower($message);
        $hint = '';

        if (str_contains($lower, 'curl error 60') || str_contains($lower, 'ssl') || str_contains($lower, 'certificate')) {
            $hint = ' The server SSL certificate could not be verified. If WHM uses a self-signed certificate, disable "Verify SSL certificate" for this server.';
        } elseif (str_contains($lower, 'curl error 6') || str_contains($lower, 'could not resolve')) {
            $hint = ' Check that the hostname is correct and resolves publicly.';
        } elseif (str_contains($lower, 'curl error 7') || str_contains($lower, 'refused') || str_contains($lower, 'failed to connect')) {
            $hint = ' Check the port (2087 for HTTPS, 2086 for HTTP) and that your firewall allows outbound connections to WHM.';
        } elseif (str_contains($lower, 'curl error 28') || str_contains($lower, 'timed out')) {
            $hint = ' The connection timed out. Check firewall or security-group rules for the WHM port.';
        }

        return "Unable to reach the WHM server: {$message}{$hint}";
    }

    public function serverVersion(): string
    {
        $data = $this->call('version');

        return (string) ($data['data']['version'] ?? 'unknown');
    }

    public function testConnection(): bool
    {
        $this->serverVersion();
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

        // WHM API 1 createacct expects the hosting plan in "plan". The older
        // "pkgname" parameter is only used when saving a new plan (savepkg=1).
        if (! empty($params['pkgname']) && empty($params['plan'])) {
            $params['plan'] = $params['pkgname'];
        }
        unset($params['pkgname']);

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
        return $this->call('removeacct', ['username' => $username]);
    }

    public function changePackage(string $username, string $package): array
    {
        return $this->call('changepackage', ['user' => $username, 'pkg' => $package]);
    }

    /**
     * Return the first account summary row for a cPanel username.
     */
    public function accountSummary(string $username): array
    {
        $data = $this->call('accountsummary', ['user' => $username]);

        return $data['data']['acct'][0] ?? [];
    }
}
