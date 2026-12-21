<?php

namespace App\Services\Registrar;

use App\Models\Registrar;
use App\Models\TldPrice;
use Illuminate\Support\Facades\Log;

class RegistrarManager
{
    public function driver(Registrar $registrar): RegistrarDriver
    {
        return match ($registrar->driver) {
            'namecheap' => new NamecheapRegistrar($registrar),
            'domainnameapi' => new DomainNameApiRegistrar($registrar),
            default => new SandboxRegistrar($registrar),
        };
    }

    public function default(): ?Registrar
    {
        return Registrar::query()->where('active', true)->orderBy('id')->first();
    }

    /**
     * Check a single domain through the active registrar, logging timing and status.
     */
    public function checkAvailability(string $domain): array
    {
        $started = microtime(true);
        $registrar = $this->default();

        if (! $registrar) {
            Log::warning('Domain availability check skipped: no active registrar', ['domain' => $domain]);

            throw new \RuntimeException('No active domain registrar is configured.');
        }

        try {
            $result = $this->driver($registrar)->checkAvailability($domain);
        } catch (\Throwable $e) {
            Log::warning('Domain availability check failed', [
                'domain' => $domain,
                'registrar_id' => $registrar->id,
                'driver' => $registrar->driver,
                'error' => $e->getMessage(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);

            throw $e;
        }

        Log::info('Domain availability checked', [
            'domain' => $domain,
            'registrar_id' => $registrar->id,
            'driver' => $registrar->driver,
            'status' => $result['status'] ?? (($result['available'] ?? null) === true ? 'AVAILABLE' : 'NOTAVAILABLE'),
            'available' => $result['available'] ?? null,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);

        return $result;
    }

    /**
     * Normalise user input into either an exact domain (brand.com) or a bare
     * search label (brand). Invalid input returns an empty string.
     */
    public function normaliseSearchInput(string $term): string
    {
        $value = strtolower(trim($term));
        $value = preg_replace('#^https?://#i', '', $value) ?? $value;
        $value = preg_split('~[/?#]~', $value, 2)[0] ?? $value;
        $value = rtrim($value, '.');

        if (str_contains($value, '.')) {
            return preg_match('/^(?!-)[a-z0-9-]{2,63}(\.[a-z]{2,})+$/', $value) ? $value : '';
        }

        $label = trim(preg_replace('/[^a-z0-9-]/', '', $value) ?? '', '-');

        return (strlen($label) >= 2 && strlen($label) <= 63) ? $label : '';
    }

    public function search(string $term): array
    {
        $started = microtime(true);
        $term = $this->normaliseSearchInput($term);

        if ($term === '') {
            Log::warning('Domain availability search skipped: invalid search term');

            return [];
        }

        $requestedDomain = str_contains($term, '.') ? $term : null;
        $label = $requestedDomain !== null ? explode('.', $requestedDomain, 2)[0] : $term;
        $requestedSuffix = $requestedDomain !== null ? substr($requestedDomain, strlen($label) + 1) : null;
        $preferred = ['com', 'net', 'org', 'io', 'co'];
        $normaliseTld = fn ($tld) => strtolower(ltrim((string) $tld, '.'));

        $registrar = $this->default();
        $tlds = collect(TldPrice::query()->where('active', true)->orderBy('tld')->get())
            ->unique(fn ($tld) => $normaliseTld($tld->tld))
            ->values();

        if ($tlds->isEmpty()) {
            $tlds = collect(['com', 'net', 'org', 'io', 'co'])->map(fn ($tld) => new TldPrice([
                'tld' => $tld, 'register_price' => 12, 'renew_price' => 14, 'transfer_price' => 12, 'margin_percent' => 20,
            ]));
        }

        $tlds = $tlds->sort(function ($a, $b) use ($preferred, $normaliseTld) {
            $ta = $normaliseTld($a->tld);
            $tb = $normaliseTld($b->tld);
            $ia = array_search($ta, $preferred, true);
            $ib = array_search($tb, $preferred, true);
            $ia = $ia === false ? count($preferred) : $ia;
            $ib = $ib === false ? count($preferred) : $ib;

            return $ia === $ib ? strcmp($ta, $tb) : $ia <=> $ib;
        })->values();

        $byTld = $tlds->keyBy(fn ($tld) => $normaliseTld($tld->tld))->all();
        $primaryExtension = $requestedSuffix ?? (isset($byTld['com']) ? 'com' : (string) array_key_first($byTld));
        $primaryDomain = $requestedDomain ?? $label.'.'.$primaryExtension;

        // The searched domain always comes first; at most four alternatives follow.
        $targets = [[
            'domain' => $primaryDomain,
            'extension' => $primaryExtension,
            'tld' => $requestedDomain !== null ? ($byTld[$requestedSuffix] ?? null) : ($byTld[$primaryExtension] ?? null),
        ]];

        foreach ($tlds as $tld) {
            $extension = $normaliseTld($tld->tld);
            $domain = $label.'.'.$extension;

            if (strtolower($domain) === strtolower($primaryDomain)) {
                continue;
            }

            $targets[] = [
                'domain' => $domain,
                'extension' => $extension,
                'tld' => $tld,
            ];

            if (count($targets) >= 5) {
                break;
            }
        }

        $domains = array_column($targets, 'domain');
        $checks = [];

        if ($registrar) {
            try {
                // Drivers run all checks concurrently (or in a single batch call)
                // and wait for every result without application-level timeouts.
                // Missing/failed checks stay unknown rather than being marked available.
                $driver = $this->driver($registrar);
                $checks = collect($driver->checkAvailabilityMany($domains))
                    ->filter(fn ($row) => is_array($row) && ! empty($row['domain']))
                    ->keyBy(fn ($row) => strtolower((string) $row['domain']))
                    ->all();
            } catch (\Throwable $e) {
                Log::error('Domain availability search failed', [
                    'term' => $term,
                    'registrar_id' => $registrar->id,
                    'driver' => $registrar->driver,
                    'tld_count' => count($domains),
                    'error' => $e->getMessage(),
                    'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                ]);
            }
        } else {
            Log::warning('Domain availability search without an active registrar', [
                'term' => $term,
                'tld_count' => count($domains),
            ]);
        }

        $results = [];
        $counts = ['available' => 0, 'taken' => 0, 'errors' => 0];

        foreach ($targets as $index => $target) {
            $domain = strtolower((string) $target['domain']);
            $tld = $target['tld'];
            $check = $registrar ? ($checks[$domain] ?? null) : null;
            $available = is_array($check) ? ($check['available'] ?? null) : null;
            $message = is_array($check)
                ? (string) ($check['message'] ?? ($available === true ? 'Available' : ($available === false ? 'Already registered' : 'Availability check unavailable.')))
                : ($registrar ? 'Availability check unavailable.' : 'No active domain registrar is configured.');

            if ($available === true) {
                $counts['available']++;
            } elseif ($available === false) {
                $counts['taken']++;
            } else {
                $counts['errors']++;

                if ($registrar && is_array($check) === false) {
                    Log::warning('Domain availability missing from registrar response', [
                        'domain' => $domain,
                        'registrar_id' => $registrar->id,
                        'driver' => $registrar->driver,
                    ]);
                }
            }

            $results[] = [
                'domain' => $domain,
                'tld' => $tld ? $tld->tld : $target['extension'],
                'primary' => $index === 0,
                'available' => $available,
                'error' => $available === null,
                'status' => is_array($check) ? ($check['status'] ?? null) : null,
                'message' => $message,
                'register_price' => $tld?->retailPrice('register'),
                'renew_price' => $tld?->retailPrice('renew'),
                'transfer_price' => $tld?->retailPrice('transfer'),
            ];
        }

        Log::info('Domain availability search completed', [
            'term' => $term,
            'primary_domain' => strtolower($primaryDomain),
            'registrar_id' => $registrar?->id,
            'driver' => $registrar?->driver,
            'tld_count' => count($domains),
            'suggestion_count' => count($domains) - 1,
            'available' => $counts['available'],
            'unavailable' => $counts['taken'],
            'errors' => $counts['errors'],
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);

        return $results;
    }
}
