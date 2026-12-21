<?php

namespace App\Services\Registrar\Concerns;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Sleep;

/**
 * Shared retry policy for read-only domain availability checks.
 *
 * Availability lookups are safe to retry. Writes (registration, renewals,
 * transfers) must never use this trait because they can debit balances.
 *
 * Reliability is prioritised over speed here: checks use generous timeouts
 * and only report an unverified result after bounded recovery attempts fail.
 */
trait RetriesAvailabilityChecks
{
    /** Initial attempt plus two recovery attempts before reporting an unverified result. */
    protected const AVAILABILITY_ATTEMPTS = 3;

    /** Backoff before each retry, in milliseconds. */
    protected const AVAILABILITY_RETRY_DELAYS_MS = [500, 1000];

    /** Generous defaults so a slow registrar is not cut off mid-response. */
    protected const DEFAULT_AVAILABILITY_TIMEOUT = 45;

    protected const DEFAULT_AVAILABILITY_CONNECT_TIMEOUT = 15;

    protected function availabilityAttempts(): int
    {
        return max(1, (int) config('services.domain_registrar.availability_attempts', self::AVAILABILITY_ATTEMPTS));
    }

    protected function availabilityTimeout(): int
    {
        return max(5, (int) config('services.domain_registrar.availability_timeout', self::DEFAULT_AVAILABILITY_TIMEOUT));
    }

    protected function availabilityConnectTimeout(): int
    {
        return max(1, (int) config('services.domain_registrar.availability_connect_timeout', self::DEFAULT_AVAILABILITY_CONNECT_TIMEOUT));
    }

    protected function isTransientHttpStatus(int $status): bool
    {
        return in_array($status, [408, 425, 429], true) || $status >= 500;
    }

    protected function isTransientMessage(?string $message): bool
    {
        if ($message === null || trim($message) === '') {
            return false;
        }

        return (bool) preg_match(
            '/rate.?limit|too many requests|temporar|timed? ?out|timeout|unavailable|service busy|try again|gateway|unable to parse|unexpected response|HTTP\s+(?:408|425|429|5\d\d)\b/i',
            $message
        );
    }

    protected function isTransientThrowable(\Throwable $e): bool
    {
        if ($e instanceof ConnectionException || $this->isTransientMessage($e->getMessage())) {
            return true;
        }

        $previous = $e->getPrevious();

        return $previous instanceof \Throwable && $previous !== $e && $this->isTransientThrowable($previous);
    }

    protected function availabilityRetryDelayMs(int $attempt): int
    {
        return self::AVAILABILITY_RETRY_DELAYS_MS[$attempt - 1] ?? 1000;
    }

    protected function waitBeforeAvailabilityRetry(int $attempt): void
    {
        Sleep::usleep($this->availabilityRetryDelayMs($attempt) * 1000);
    }
}
