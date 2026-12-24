<?php

namespace App\Services\GoogleCalendar;

use GuzzleHttp\Exception\ConnectException;
use RuntimeException;
use Throwable;

/**
 * A failed call to Google Calendar, classified once so callers can decide
 * whether to retry (rate limit, Google outage, network) or to stop and record
 * the failure (bad credentials, bad request, missing setup).
 */
class GoogleCalendarException extends RuntimeException
{
    /** Google's per-error reasons that mean "slow down and try again". */
    private const RETRYABLE_REASONS = [
        'rateLimitExceeded',
        'userRateLimitExceeded',
        'quotaExceeded',
        'backendError',
    ];

    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?string $reason = null,
        public readonly bool $retryable = false,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus ?? 0, $previous);
    }

    public static function notConfigured(string $message): self
    {
        return new self($message, null, 'notConfigured', false);
    }

    public static function fromThrowable(Throwable $e): self
    {
        if ($e instanceof self) {
            return $e;
        }

        if ($e instanceof ConnectException) {
            return new self('Could not reach Google: '.$e->getMessage(), null, 'network', true, $e);
        }

        if ($e instanceof \Google\Service\Exception) {
            $status = (int) $e->getCode();
            $errors = $e->getErrors() ?? [];
            $reason = is_array($errors[0] ?? null) ? ($errors[0]['reason'] ?? null) : null;

            return new self(
                sprintf('Google Calendar returned %d%s: %s', $status, $reason ? " ({$reason})" : '', self::briefMessage($e)),
                $status ?: null,
                $reason,
                self::isRetryable($status, $reason),
                $e
            );
        }

        return new self('Google Calendar call failed: '.$e->getMessage(), null, null, false, $e);
    }

    public static function isRetryable(int $status, ?string $reason): bool
    {
        if ($status === 429 || in_array($status, [500, 502, 503, 504], true)) {
            return true;
        }

        return $status === 403 && in_array($reason, self::RETRYABLE_REASONS, true);
    }

    /** The event is already gone, which is what a delete wanted. */
    public function isGone(): bool
    {
        return in_array($this->httpStatus, [404, 410], true);
    }

    /**
     * Google puts a JSON body in the exception message; keep only its
     * human-readable part so logs and the status table stay short.
     */
    private static function briefMessage(\Google\Service\Exception $e): string
    {
        $decoded = json_decode($e->getMessage(), true);
        $message = is_array($decoded) ? ($decoded['error']['message'] ?? null) : null;

        return mb_substr((string) ($message ?? $e->getMessage()), 0, 500);
    }
}
