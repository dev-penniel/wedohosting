<?php

namespace App\Services\Registrar;

use App\Models\Registrar;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * DomainNameAPI (DNA Rest API v1) reseller driver.
 *
 * Docs: https://www.domainnameapi.com/docs/
 * Live base URL: https://api.domainresellerapi.com/api/v1
 * Test base URL: https://ote.domainresellerapi.com/api/v1
 *
 * Credentials:
 *  - registrar.username  = Reseller ID (GUID sent in the `__reseller` header)
 *  - registrar.api_key   = API key (sent in the `X-API-KEY` header)
 */
class DomainNameApiRegistrar implements RegistrarDriver
{
    /** Common ISO country -> international dialing code used to split contact phone numbers. */
    protected const DIALING_CODES = [
        'NG' => '234', 'US' => '1', 'CA' => '1', 'GB' => '44', 'TR' => '90',
        'ZA' => '27', 'KE' => '254', 'GH' => '233', 'DE' => '49', 'FR' => '33',
        'IN' => '91', 'AU' => '61', 'AE' => '971', 'NL' => '31', 'ES' => '34',
        'IT' => '39', 'BR' => '55', 'MX' => '52', 'JP' => '81', 'CN' => '86',
    ];

    public function __construct(protected Registrar $registrar) {}

    protected function baseUrl(): string
    {
        return $this->registrar->sandbox
            ? 'https://ote.domainresellerapi.com/api/v1'
            : 'https://api.domainresellerapi.com/api/v1';
    }

    /** Availability lookups are short and run concurrently, so use a tighter timeout. */
    protected const SEARCH_TIMEOUT = 10;

    protected const CONNECT_TIMEOUT = 5;

    protected function authHeaders(): array
    {
        return [
            'X-API-KEY' => (string) $this->registrar->api_key,
            '__reseller' => (string) $this->registrar->username,
            'Accept' => 'application/json',
            'X-Correlation-ID' => (string) Str::uuid(),
        ];
    }

    protected function assertCredentials(): void
    {
        if (blank($this->registrar->api_key)) {
            throw new \RuntimeException('DomainNameAPI API key is not configured.');
        }

        if (blank($this->registrar->username)) {
            throw new \RuntimeException('DomainNameAPI reseller ID is not configured.');
        }
    }

    protected function client(): PendingRequest
    {
        return Http::withHeaders($this->authHeaders())
            ->connectTimeout(self::CONNECT_TIMEOUT)
            ->timeout(30)
            ->acceptJson();
    }

    /**
     * @throws \RuntimeException
     */
    protected function request(string $method, string $path, array $payload = [], array $query = []): array
    {
        $this->assertCredentials();

        $url = $this->baseUrl().'/'.ltrim($path, '/');

        if ($query !== []) {
            $url .= '?'.http_build_query($query);
        }

        $options = $payload === [] ? [] : ['json' => $payload];
        $domain = $payload['domainName'] ?? $query['domainName'] ?? null;
        $started = microtime(true);

        // Never auto-retry writes: registration and renewal debit the reseller balance.
        try {
            $response = $this->client()->send($method, $url, $options);
        } catch (ConnectionException $e) {
            Log::warning('DomainNameAPI request failed', [
                'registrar_id' => $this->registrar->id,
                'method' => $method,
                'path' => $path,
                'domain' => $domain,
                'error' => $e->getMessage(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);

            throw new \RuntimeException('Could not reach DomainNameAPI: '.$e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            $message = $this->errorMessage($response);

            Log::warning('DomainNameAPI request failed', [
                'registrar_id' => $this->registrar->id,
                'method' => $method,
                'path' => $path,
                'domain' => $domain,
                'http_status' => $response->status(),
                'reason' => $message,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);

            throw new \RuntimeException($message);
        }

        if ($response->status() === 204 || trim($response->body()) === '') {
            return [];
        }

        $data = $response->json();

        if (! is_array($data)) {
            Log::warning('DomainNameAPI unexpected response', [
                'registrar_id' => $this->registrar->id,
                'method' => $method,
                'path' => $path,
                'domain' => $domain,
                'http_status' => $response->status(),
            ]);

            throw new \RuntimeException('DomainNameAPI returned an unexpected response.');
        }

        if (($data['success'] ?? true) === false) {
            $message = $this->payloadError($data);

            Log::warning('DomainNameAPI API error', [
                'registrar_id' => $this->registrar->id,
                'method' => $method,
                'path' => $path,
                'domain' => $domain,
                'http_status' => $response->status(),
                'reason' => $message,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);

            throw new \RuntimeException($message);
        }

        return $data;
    }

    protected function errorMessage(Response $response): string
    {
        $data = $response->json();

        if (is_array($data)) {
            return $this->payloadError($data, 'DomainNameAPI returned HTTP '.$response->status().'.');
        }

        $body = trim(strip_tags((string) $response->body()));

        return $body !== '' ? Str::limit($body, 300) : 'DomainNameAPI returned HTTP '.$response->status().'.';
    }

    protected function payloadError(array $data, ?string $fallback = null): string
    {
        $error = $data['error'] ?? null;

        if (is_array($error)) {
            $code = $error['code'] ?? null;
            $message = $error['message'] ?? $error['details'] ?? null;

            if ($code || $message) {
                return trim(implode(': ', array_filter([$code, $message])));
            }
        }

        if (is_string($error) && $error !== '') {
            $message = is_string($data['message'] ?? null) ? $data['message'] : null;

            return trim($error.($message ? ': '.$message : ''));
        }

        if (isset($data['validationErrors']) && is_array($data['validationErrors'])) {
            $messages = collect($data['validationErrors'])
                ->map(function ($item) {
                    if (is_string($item)) {
                        return $item;
                    }

                    if (is_array($item)) {
                        $members = collect($item['members'] ?? [])->filter()->implode(', ');

                        return trim(($members ? $members.': ' : '').($item['message'] ?? ''));
                    }

                    return null;
                })
                ->filter()
                ->implode(' ');

            if ($messages !== '') {
                return $messages;
            }
        }

        foreach (['message', 'reason', 'errorMessage'] as $key) {
            if (is_string($data[$key] ?? null) && $data[$key] !== '') {
                return $data[$key];
            }
        }

        return $fallback ?: 'DomainNameAPI request failed.';
    }

    protected function availabilityResult(string $domain, array $data): array
    {
        $info = is_array($data['info'] ?? null) ? $data['info'] : [];
        $status = strtoupper(trim((string) ($info['status'] ?? '')));

        $available = match (true) {
            $status === 'AVAILABLE' => true,
            in_array($status, ['NOTAVAILABLE', 'UNAVAILABLE', 'TAKEN', 'REGISTERED'], true) => false,
            default => null,
        };

        $message = match (true) {
            $available === true => 'Domain is available.',
            $available === false => (string) (($info['reason'] ?? $data['reason'] ?? '') ?: 'Domain is not available.'),
            default => 'Availability check returned an unknown status.',
        };

        return [
            'domain' => $info['domainName'] ?? $domain,
            'available' => $available,
            'premium' => (bool) ($info['isPremium'] ?? false),
            'price' => isset($info['price']) ? (float) $info['price'] : null,
            'currency' => $info['currency'] ?? null,
            'status' => $status ?: 'UNKNOWN',
            'error' => $available === null,
            'requires_documents' => (bool) ($info['isDocumentRequired'] ?? false),
            'message' => $message,
        ];
    }

    protected function availabilityUnavailable(string $domain, string $message = 'Availability check unavailable.'): array
    {
        return [
            'domain' => $domain,
            'available' => null,
            'premium' => false,
            'price' => null,
            'currency' => null,
            'status' => 'ERROR',
            'error' => true,
            'requires_documents' => false,
            'message' => $message,
        ];
    }

    protected function parseAvailabilityResponse(string $domain, Response $response): array
    {
        $data = $response->json();

        if ($response->failed()) {
            $reason = $this->errorMessage($response);

            Log::warning('Domain availability check failed', [
                'registrar_id' => $this->registrar->id,
                'domain' => $domain,
                'http_status' => $response->status(),
                'reason' => $reason,
            ]);

            return $this->availabilityUnavailable($domain);
        }

        if (! is_array($data)) {
            Log::warning('Domain availability check returned an unexpected response', [
                'registrar_id' => $this->registrar->id,
                'domain' => $domain,
                'http_status' => $response->status(),
            ]);

            return $this->availabilityUnavailable($domain);
        }

        if (($data['success'] ?? true) === false) {
            Log::warning('Domain availability check API error', [
                'registrar_id' => $this->registrar->id,
                'domain' => $domain,
                'http_status' => $response->status(),
                'reason' => $this->payloadError($data),
            ]);

            return $this->availabilityUnavailable($domain);
        }

        $result = $this->availabilityResult($domain, $data);

        if (($result['available'] ?? null) === null) {
            Log::warning('Domain availability check returned an unknown status', [
                'registrar_id' => $this->registrar->id,
                'domain' => $domain,
                'status' => $result['status'] ?? null,
            ]);
        }

        return $result;
    }

    public function checkAvailability(string $domain): array
    {
        $data = $this->request('POST', 'domains/search', ['domainName' => $domain]);

        return $this->availabilityResult($domain, $data);
    }

    public function checkAvailabilityMany(array $domains): array
    {
        $domains = array_values(array_unique(array_filter(array_map(
            fn ($domain) => strtolower(trim((string) $domain)),
            $domains
        ))));

        if ($domains === []) {
            return [];
        }

        $this->assertCredentials();

        $url = $this->baseUrl().'/domains/search';
        $started = microtime(true);

        try {
            $responses = Http::pool(function (Pool $pool) use ($domains, $url) {
                $requests = [];

                foreach ($domains as $domain) {
                    $requests[$domain] = $pool->as($domain)
                        ->withHeaders($this->authHeaders())
                        ->acceptJson()
                        ->asJson()
                        ->connectTimeout(self::CONNECT_TIMEOUT)
                        ->timeout(self::SEARCH_TIMEOUT)
                        ->post($url, ['domainName' => $domain]);
                }

                return $requests;
            });
        } catch (\Throwable $e) {
            Log::error('Domain availability batch failed', [
                'registrar_id' => $this->registrar->id,
                'domains' => count($domains),
                'error' => $e->getMessage(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);

            return array_map(fn ($domain) => $this->availabilityUnavailable($domain), $domains);
        }

        $results = [];

        foreach ($domains as $domain) {
            $response = $responses[$domain] ?? null;

            if ($response instanceof Response) {
                $results[] = $this->parseAvailabilityResponse($domain, $response);
            } else {
                $error = $response instanceof \Throwable ? $response->getMessage() : 'No response received.';

                Log::warning('Domain availability request failed', [
                    'registrar_id' => $this->registrar->id,
                    'domain' => $domain,
                    'error' => $error,
                ]);

                $results[] = $this->availabilityUnavailable($domain);
            }
        }

        $available = count(array_filter($results, fn ($result) => ($result['available'] ?? null) === true));
        $taken = count(array_filter($results, fn ($result) => ($result['available'] ?? null) === false));

        Log::info('Domain availability batch checked', [
            'registrar_id' => $this->registrar->id,
            'domains' => count($domains),
            'available' => $available,
            'unavailable' => $taken,
            'errors' => count($domains) - $available - $taken,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);

        return $results;
    }

    public function register(string $domain, int $years, array $contact = []): array
    {
        $data = $this->request('POST', 'domains/register-with-contacts', [
            'domainName' => $domain,
            'period' => max(1, $years),
            'nameServers' => $this->nameServers(),
            'contacts' => [$this->contactPayload($contact)],
        ]);

        return $this->operationResult($domain, $data, Carbon::now()->addYears(max(1, $years)));
    }

    public function renew(string $domain, int $years): array
    {
        $years = max(1, $years);

        $data = $this->request('POST', 'domains/renew', [
            'domainName' => $domain,
            'period' => $years,
        ]);

        return $this->operationResult($domain, $data, Carbon::now()->addYears($years));
    }

    public function transfer(string $domain, string $authCode): array
    {
        $data = $this->request('POST', 'domains/transfer', [
            'domainName' => $domain,
            'authCode' => $authCode,
            'period' => 1,
        ]);

        $result = $this->operationResult($domain, $data, Carbon::now()->addYear());
        $result['status'] = $result['status'] ?: 'pending';

        return $result;
    }

    public function getInfo(string $domain): array
    {
        $data = $this->request('GET', 'domains/info', [], ['domainName' => $domain]);

        // Normalised aliases so the admin domain sync works across drivers.
        if (isset($data['expirationDate'])) {
            $data['expiry_date'] = $data['expirationDate'];
        }

        return $data;
    }

    public function getDns(string $domain): array
    {
        $sets = $this->request('GET', 'domains/zones', [], ['domainName' => $domain]);
        $sets = array_is_list($sets) ? $sets : ($sets['items'] ?? []);

        $records = [];

        foreach ($sets as $set) {
            if (! is_array($set)) {
                continue;
            }

            $type = strtoupper((string) ($set['type'] ?? ''));

            // SOA is managed by the API when the zone is created.
            if ($type === '' || $type === 'SOA') {
                continue;
            }

            $name = $this->relativeName((string) ($set['name'] ?? ''), $domain);

            foreach (($set['records'] ?? []) as $record) {
                $value = is_array($record) ? (string) ($record['content'] ?? '') : (string) $record;

                if ($value === '') {
                    continue;
                }

                $records[] = [
                    'type' => $type,
                    'name' => $name,
                    'value' => $value,
                    'ttl' => (int) ($set['ttl'] ?? 3600),
                    'priority' => $type === 'MX' ? (int) strtok($value, ' ') : null,
                    'disabled' => is_array($record) && (bool) ($record['disabled'] ?? false),
                ];
            }
        }

        return $records;
    }

    public function setDns(string $domain, array $records): array
    {
        $desired = [];

        foreach ($records as $record) {
            $type = strtoupper(trim((string) ($record['type'] ?? 'A')));

            if ($type === '' || $type === 'SOA') {
                continue;
            }

            $name = trim((string) ($record['name'] ?? '@'));
            $name = $name === '' ? '@' : $name;
            $ttl = max(60, min(86400, (int) ($record['ttl'] ?? 3600)));
            $value = $this->normaliseValue($type, (string) ($record['value'] ?? ''));

            if ($value === '') {
                continue;
            }

            $key = strtolower($name).'|'.$type;
            $desired[$key] ??= ['name' => $name, 'type' => $type, 'ttl' => $ttl, 'contents' => []];
            $desired[$key]['contents'][] = $value;
        }

        $existing = [];

        $sets = $this->request('GET', 'domains/zones', [], ['domainName' => $domain]);
        $sets = array_is_list($sets) ? $sets : ($sets['items'] ?? []);

        foreach ($sets as $set) {
            if (! is_array($set)) {
                continue;
            }

            $type = strtoupper((string) ($set['type'] ?? ''));

            if ($type === '' || $type === 'SOA') {
                continue;
            }

            $name = $this->relativeName((string) ($set['name'] ?? ''), $domain);
            $key = strtolower($name).'|'.$type;

            $existing[$key] = [
                'name' => $name,
                'type' => $type,
                'records' => collect($set['records'] ?? [])
                    ->map(fn ($r) => is_array($r) ? (string) ($r['content'] ?? '') : (string) $r)
                    ->filter(fn ($v) => $v !== '')
                    ->values()
                    ->all(),
            ];
        }

        // Upsert desired record sets.
        foreach ($desired as $key => $set) {
            $zoneStruct = [
                'name' => $set['name'],
                'type' => $set['type'],
                'ttl' => $set['ttl'],
                'contents' => array_values(array_unique($set['contents'])),
            ];

            if (isset($existing[$key])) {
                $this->request('PUT', 'domains/zones', ['zoneStruct' => $zoneStruct], [
                    'domainName' => $domain,
                    'recordName' => $set['name'],
                ]);
            } else {
                $this->request('POST', 'domains/zones', ['zoneStruct' => $zoneStruct], [
                    'domainName' => $domain,
                ]);
            }
        }

        // Remove record sets that are no longer wanted (the zone API deletes one value at a time).
        foreach ($existing as $key => $set) {
            if (isset($desired[$key])) {
                continue;
            }

            foreach ($set['records'] as $value) {
                $this->request('DELETE', 'domains/zones', [
                    'name' => $set['name'] === '@' ? $domain : $set['name'].'.'.$domain,
                    'recordType' => $set['type'],
                    'record' => $value,
                ], ['domainName' => $domain]);
            }
        }

        return ['success' => true, 'records' => $records];
    }

    public function testConnection(): bool
    {
        $account = $this->request('GET', 'resellers/me');

        if (! empty($account['isBalanceSuspended'])) {
            throw new \RuntimeException('DomainNameAPI reseller account balance is suspended.');
        }

        return true;
    }

    protected function operationResult(string $domain, array $data, Carbon $fallbackExpiry): array
    {
        $expiry = $data['expirationDate'] ?? null;

        return [
            'success' => true,
            'domain' => $domain,
            'domain_id' => $data['domainId'] ?? null,
            'status' => $data['status'] ?? null,
            'expires_at' => $expiry ? Carbon::parse($expiry) : $fallbackExpiry,
            'message' => $data['message'] ?? null,
            'raw' => $data,
        ];
    }

    protected function nameServers(): array
    {
        $nameservers = collect($this->registrar->nameservers ?? [])
            ->map(fn ($ns) => trim((string) $ns))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($nameservers === []) {
            throw new \RuntimeException('Add at least one default name server to the registrar before registering domains.');
        }

        return $nameservers;
    }

    protected function contactPayload(array $contact): array
    {
        $country = strtoupper((string) ($contact['country'] ?? 'NG')) ?: 'NG';
        [$countryCode, $phone] = $this->splitPhone((string) ($contact['phone'] ?? ''), $country);

        $payload = [
            'contactType' => 'Registrant',
            'firstName' => $contact['first_name'] ?? 'WEDO',
            'lastName' => $contact['last_name'] ?? 'Client',
            'eMail' => $contact['email'] ?? 'support@wedo.test',
            'address' => $contact['address1'] ?? '1 Hosting Way',
            'city' => $contact['city'] ?? 'Lagos',
            'state' => $contact['state'] ?? ($contact['city'] ?? 'Lagos'),
            'postalCode' => $contact['postcode'] ?? '100001',
            'country' => $country,
            'phoneCountryCode' => $countryCode,
            'phone' => $phone,
        ];

        if (! empty($contact['company'])) {
            $payload['companyName'] = $contact['company'];
        }

        return $payload;
    }

    /**
     * DomainNameAPI expects the dialing code and subscriber number separately, digits only (no "+").
     *
     * @return array{0: string, 1: string}
     */
    protected function splitPhone(string $phone, string $country): array
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $dial = self::DIALING_CODES[$country] ?? null;

        if (str_starts_with(trim($phone), '+') && $digits !== '') {
            if ($dial && str_starts_with($digits, $dial) && strlen($digits) > strlen($dial)) {
                return [$dial, substr($digits, strlen($dial))];
            }

            $codes = array_unique(array_values(self::DIALING_CODES));
            usort($codes, fn ($a, $b) => strlen($b) <=> strlen($a));

            foreach ($codes as $code) {
                if (str_starts_with($digits, $code) && strlen($digits) > strlen($code) + 5) {
                    return [$code, substr($digits, strlen($code))];
                }
            }
        }

        if ($dial) {
            if (str_starts_with($digits, $dial) && strlen($digits) > strlen($dial) + 5) {
                return [$dial, substr($digits, strlen($dial))];
            }

            return [$dial, $digits !== '' ? $digits : '8000000000'];
        }

        return ['1', $digits !== '' ? $digits : '8000000000'];
    }

    protected function relativeName(string $name, string $domain): string
    {
        $name = rtrim(trim($name), '.');
        $domain = strtolower(rtrim(trim($domain), '.'));
        $lower = strtolower($name);

        if ($name === '' || $lower === $domain) {
            return '@';
        }

        if (str_ends_with($lower, '.'.$domain)) {
            return substr($name, 0, -strlen($domain) - 1) ?: '@';
        }

        return $name;
    }

    protected function normaliseValue(string $type, string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        // MX values are "priority host"; default the priority when the user omits it.
        if ($type === 'MX' && ! preg_match('/^\d+\s+\S/', $value)) {
            $value = '10 '.$value;
        }

        return $value;
    }
}
