<?php

namespace App\Services\Registrar;

use App\Models\Registrar;
use Illuminate\Support\Facades\Http;

class NamecheapRegistrar implements RegistrarDriver
{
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

    protected function call(string $command, array $params = []): array
    {
        $response = Http::timeout(30)
            ->asForm()
            ->get($this->endpoint(), array_merge($this->baseParams($command), $params));

        if ($response->failed()) {
            throw new \RuntimeException('Namecheap API returned HTTP '.$response->status());
        }

        $xml = @simplexml_load_string($response->body());

        if ($xml === false) {
            throw new \RuntimeException('Unable to parse Namecheap response.');
        }

        if (strtolower((string) $xml['Status']) !== 'ok') {
            throw new \RuntimeException((string) ($xml->Errors->Error[0] ?? 'Unknown Namecheap error'));
        }

        return json_decode(json_encode($xml), true) ?: [];
    }

    public function checkAvailability(string $domain): array
    {
        $result = $this->call('namecheap.domains.check', ['DomainList' => $domain]);
        $domainResult = $result['CommandResponse']['DomainCheckResult'] ?? [];
        $attrs = $domainResult['@attributes'] ?? $domainResult;

        return [
            'domain' => $domain,
            'available' => filter_var($attrs['Available'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'premium' => filter_var($attrs['IsPremiumName'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'price' => (float) ($attrs['PremiumRegistrationPrice'] ?? 0) ?: null,
        ];
    }

    protected function contactParams(array $contact): array
    {
        $defaults = [
            'FirstName' => $contact['first_name'] ?? 'WEDO',
            'LastName' => $contact['last_name'] ?? 'Client',
            'Address1' => $contact['address1'] ?? '1 Hosting Way',
            'City' => $contact['city'] ?? 'Lagos',
            'StateProvince' => $contact['state'] ?? 'Lagos',
            'PostalCode' => $contact['postcode'] ?? '100001',
            'Country' => $contact['country'] ?? 'NG',
            'Phone' => $contact['phone'] ?? '+234.8000000000',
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
