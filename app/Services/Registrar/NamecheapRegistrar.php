<?php

namespace App\Services\Registrar;

use App\Models\Registrar;
use App\Services\Registrar\Concerns\RetriesAvailabilityChecks;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NamecheapRegistrar implements RegistrarDriver
{
    use RetriesAvailabilityChecks;

    public function __construct(protected Registrar $registrar) {}

    protected function endpoint(): string
    {
        return $this->registrar->sandbox
            ? 'https://api.sandbox.namecheap.com/xml.response'
            : 'https://api.namecheap.com/xml.response';
    }

    protected function baseParams(string $command): array
    {
        return [
            'ApiUser' => $this->registrar->username,
            'ApiKey' => $this->registrar->api_key,
            'UserName' => $this->registrar->username,
            'ClientIp' => config('services.namecheap.client_ip', request()->ip() ?? '127.0.0.1'),
            'Command' => $command,
        ];
    }

    protected function http(bool $forAvailability = false): PendingRequest
    {
        $request = Http::asForm();

        return $forAvailability
            ? $this->withoutAvailabilityTimeouts($request)
            : $request->timeout(30)->connectTimeout(10);
    }

    protected function call(string $command, array $params = [], bool $forAvailability = false): array
    {
        $started = microtime(true);

        try {
            $response = $this->http($forAvailability)
                ->get($this->endpoint(), array_merge($this->baseParams($command), $params));
        } catch (ConnectionException $e) {
            Log::warning('Namecheap request failed', [
                'registrar_id' => $this->registrar->id,
                'command' => $command,
                'error' => $e->getMessage(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);

            throw new \RuntimeException('Could not reach Namecheap: '.$e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            Log::warning('Namecheap HTTP error', [
                'registrar_id' => $this->registrar->id,
                'command' => $command,
                'http_status' => $response->status(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);

            throw new \RuntimeException('Namecheap API returned HTTP '.$response->status());
        }

        $xml = @simplexml_load_string($response->body());

        if ($xml === false) {
            Log::warning('Namecheap response parse failed', [
                'registrar_id' => $this->registrar->id,
                'command' => $command,
                'http_status' => $response->status(),
            ]);

            throw new \RuntimeException('Unable to parse Namecheap response.');
        }

        if (strtolower((string) $xml['Status']) !== 'ok') {
            $error = (string) ($xml->Errors->Error[0] ?? 'Unknown Namecheap error');

            Log::warning('Namecheap API error', [
                'registrar_id' => $this->registrar->id,
                'command' => $command,
                'http_status' => $response->status(),
                'reason' => $error,
            ]);

            throw new \RuntimeException($error);
        }

        return json_decode(json_encode($xml), true) ?: [];
    }

    protected function availabilityRow(string $domain, array $attrs): array
    {
        if (! array_key_exists('Available', $attrs)) {
            return $this->availabilityUnavailable($domain);
        }

        $available = filter_var($attrs['Available'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if (! is_bool($available)) {
            return $this->availabilityUnavailable($domain);
        }

        return [
            'domain' => strtolower((string) ($attrs['Domain'] ?? $domain)),
            'available' => $available,
            'premium' => filter_var($attrs['IsPremiumName'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'price' => (float) ($attrs['PremiumRegistrationPrice'] ?? 0) ?: null,
            'status' => $available ? 'AVAILABLE' : 'NOTAVAILABLE',
            'error' => false,
            'message' => $available ? 'Domain is available.' : 'Domain is already registered.',
        ];
    }

    protected function availabilityUnavailable(string $domain): array
    {
        return [
            'domain' => $domain,
            'available' => null,
            'premium' => false,
            'price' => null,
            'status' => 'ERROR',
            'error' => true,
            'message' => 'Availability check unavailable.',
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function parseCheckResults(array $result, ?string $fallbackDomain = null): array
    {
        $rows = $result['CommandResponse']['DomainCheckResult'] ?? [];

        if (! is_array($rows) || $rows === []) {
            return [];
        }

        if (isset($rows['@attributes'])) {
            $rows = [$rows];
        } elseif (array_key_exists('Domain', $rows) || array_key_exists('Available', $rows)) {
            $rows = [$rows];
        }

        $fallbackDomain = $fallbackDomain !== null ? strtolower(trim($fallbackDomain)) : null;
        $byDomain = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $attrs = is_array($row['@attributes'] ?? null) ? $row['@attributes'] : $row;
            $name = strtolower(trim((string) ($attrs['Domain'] ?? '')));

            if ($name === '' && $fallbackDomain !== null && count($rows) === 1) {
                $name = $fallbackDomain;
            }

            if ($name !== '') {
                $byDomain[$name] = $this->availabilityRow($name, $attrs);
            }
        }

        return $byDomain;
    }

    public function checkAvailability(string $domain): array
    {
        $attempts = $this->availabilityAttempts();
        $last = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            if ($attempt > 1) {
                $this->waitBeforeAvailabilityRetry($attempt - 1);
            }

            try {
                $result = $this->call('namecheap.domains.check', ['DomainList' => $domain], true);
            } catch (\Throwable $e) {
                if (! $this->isTransientThrowable($e) || $attempt >= $attempts) {
                    Log::warning('Namecheap availability check failed', [
                        'registrar_id' => $this->registrar->id,
                        'domain' => $domain,
                        'attempts' => $attempt,
                        'error' => $e->getMessage(),
                    ]);

                    return $this->availabilityUnavailable($domain);
                }

                Log::warning('Namecheap availability check failed; retrying', [
                    'registrar_id' => $this->registrar->id,
                    'domain' => $domain,
                    'attempt' => $attempt,
                    'max_attempts' => $attempts,
                    'retry_in_ms' => $this->availabilityRetryDelayMs($attempt),
                    'error' => $e->getMessage(),
                ]);

                continue;
            }

            $byDomain = $this->parseCheckResults($result, $domain);
            $row = $byDomain[strtolower($domain)] ?? null;
            $last = is_array($row) ? $row : null;

            if (is_array($row) && ($row['available'] ?? null) !== null) {
                return $row;
            }

            if ($attempt < $attempts) {
                Log::warning('Namecheap availability check unresolved; retrying', [
                    'registrar_id' => $this->registrar->id,
                    'domain' => $domain,
                    'attempt' => $attempt,
                    'max_attempts' => $attempts,
                    'retry_in_ms' => $this->availabilityRetryDelayMs($attempt),
                ]);
            }
        }

        Log::warning('Namecheap availability check unavailable after retries', [
            'registrar_id' => $this->registrar->id,
            'domain' => $domain,
            'attempts' => $attempts,
        ]);

        return $last ?? $this->availabilityUnavailable($domain);
    }

    public function checkAvailabilityMany(array $domains): array
    {
        $domains = array_values(array_unique(array_filter(array_map(fn ($domain) => strtolower(trim((string) $domain)), $domains))));

        if ($domains === []) {
            return [];
        }

        $started = microtime(true);
        $attempts = $this->availabilityAttempts();
        $pending = $domains;
        $results = [];
        $usedAttempts = 0;

        for ($attempt = 1; $attempt <= $attempts && $pending !== []; $attempt++) {
            $usedAttempts = $attempt;

            if ($attempt > 1) {
                $this->waitBeforeAvailabilityRetry($attempt - 1);
            }

            try {
                // Namecheap accepts multiple domains in a single DomainList request.
                $result = $this->call('namecheap.domains.check', ['DomainList' => implode(',', $pending)], true);
                $byDomain = $this->parseCheckResults($result);
                $nextPending = [];

                foreach ($pending as $domain) {
                    $row = $byDomain[$domain] ?? null;

                    if (is_array($row) && ($row['available'] ?? null) !== null) {
                        $results[$domain] = $row;
                    } else {
                        $nextPending[] = $domain;
                    }
                }

                if ($nextPending !== [] && $attempt < $attempts) {
                    Log::warning('Namecheap availability checks failed; retrying', [
                        'registrar_id' => $this->registrar->id,
                        'domains' => $nextPending,
                        'attempt' => $attempt,
                        'max_attempts' => $attempts,
                        'retry_in_ms' => $this->availabilityRetryDelayMs($attempt),
                    ]);
                }

                $pending = array_values($nextPending);
            } catch (\Throwable $e) {
                if ($this->isTransientThrowable($e) && $attempt < $attempts) {
                    Log::warning('Namecheap batch availability failed; retrying', [
                        'registrar_id' => $this->registrar->id,
                        'domains' => $pending,
                        'attempt' => $attempt,
                        'max_attempts' => $attempts,
                        'retry_in_ms' => $this->availabilityRetryDelayMs($attempt),
                        'error' => $e->getMessage(),
                        'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                    ]);

                    continue;
                }

                Log::warning('Namecheap batch availability failed', [
                    'registrar_id' => $this->registrar->id,
                    'domains' => count($pending),
                    'attempt' => $attempt,
                    'max_attempts' => $attempts,
                    'error' => $e->getMessage(),
                    'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                ]);

                foreach ($pending as $domain) {
                    $results[$domain] = $this->availabilityUnavailable($domain);
                }

                $pending = [];
            }
        }

        foreach ($pending as $domain) {
            $results[$domain] = $this->availabilityUnavailable($domain);

            Log::warning('Namecheap availability check unavailable after retries', [
                'registrar_id' => $this->registrar->id,
                'domain' => $domain,
                'attempts' => $usedAttempts,
            ]);
        }

        $ordered = array_map(
            fn (string $domain) => $results[$domain] ?? $this->availabilityUnavailable($domain),
            $domains
        );

        $available = count(array_filter($ordered, fn ($result) => ($result['available'] ?? null) === true));
        $taken = count(array_filter($ordered, fn ($result) => ($result['available'] ?? null) === false));

        Log::info('Namecheap availability checked', [
            'registrar_id' => $this->registrar->id,
            'domains' => count($domains),
            'available' => $available,
            'unavailable' => $taken,
            'errors' => count($domains) - $available - $taken,
            'attempts' => $usedAttempts,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);

        return $ordered;
    }

    protected function contactParams(array $contact): array
    {
        $defaults = [
            'FirstName' => $contact['first_name'] ?? 'WEDO',
            'LastName' => $contact['last_name'] ?? 'Client',
            'Address1' => $contact['address1'] ?? '1 Hosting Way',
            'City' => $contact['city'] ?? 'Cape Town',
            'StateProvince' => $contact['state'] ?? 'Western Cape',
            'PostalCode' => $contact['postcode'] ?? '8001',
            'Country' => $contact['country'] ?? 'ZA',
            'Phone' => $contact['phone'] ?? '+27.2100000000',
            'EmailAddress' => $contact['email'] ?? 'support@wedo.test',
        ];

        $params = [];
        foreach (['Registrant', 'Tech', 'Admin', 'AuxBilling'] as $role) {
            foreach ($defaults as $key => $value) {
                $params[$role.$key] = $value;
            }
        }

        return $params;
    }

    public function register(string $domain, int $years, array $contact = []): array
    {
        [$sld, $tld] = array_pad(explode('.', $domain, 2), 2, 'com');

        $this->call('namecheap.domains.create', array_merge($this->contactParams($contact), [
            'DomainName' => $domain,
            'Years' => $years,
            'SLD' => $sld,
            'TLD' => $tld,
        ]));

        return ['success' => true, 'domain' => $domain, 'expires_at' => now()->addYears($years)];
    }

    public function renew(string $domain, int $years): array
    {
        $this->call('namecheap.domains.renew', ['DomainName' => $domain, 'Years' => $years]);

        return ['success' => true, 'domain' => $domain, 'expires_at' => now()->addYears($years)];
    }

    public function transfer(string $domain, string $authCode): array
    {
        $this->call('namecheap.domains.transfer.create', ['DomainName' => $domain, 'EPPCode' => $authCode, 'Years' => 1]);

        return ['success' => true, 'domain' => $domain, 'status' => 'pending_transfer'];
    }

    public function getInfo(string $domain): array
    {
        return $this->call('namecheap.domains.getinfo', ['DomainName' => $domain]);
    }

    protected function splitDomain(string $domain): array
    {
        return array_pad(explode('.', $domain, 2), 2, 'com');
    }

    public function getDns(string $domain): array
    {
        [$sld, $tld] = $this->splitDomain($domain);
        $result = $this->call('namecheap.domains.dns.getHosts', ['SLD' => $sld, 'TLD' => $tld]);

        return $result['CommandResponse']['DomainDNSGetHostsResult']['host'] ?? [];
    }

    public function setDns(string $domain, array $records): array
    {
        [$sld, $tld] = $this->splitDomain($domain);
        $params = ['SLD' => $sld, 'TLD' => $tld];
        foreach (array_values($records) as $i => $record) {
            $n = $i + 1;
            $params["HostName{$n}"] = $record['name'] ?? '@';
            $params["RecordType{$n}"] = $record['type'] ?? 'A';
            $params["Address{$n}"] = $record['value'] ?? '';
            $params["TTL{$n}"] = $record['ttl'] ?? 3600;
            if (($record['type'] ?? '') === 'MX') {
                $params["MXPref{$n}"] = $record['priority'] ?? 10;
            }
        }

        $this->call('namecheap.domains.dns.setHosts', $params);

        return ['success' => true, 'records' => $records];
    }

    public function testConnection(): bool
    {
        $this->call('namecheap.users.getBalances');

        return true;
    }
}
