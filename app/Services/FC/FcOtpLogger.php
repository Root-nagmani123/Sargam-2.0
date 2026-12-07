<?php

namespace App\Services\FC;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Writes one fc_otp_logs row per FC OTP message per channel (sms / email).
 *
 * Best-effort like the rest of FcNotifyService: a missing table (migration not run yet)
 * or a failed insert is logged and never blocks the OTP. The OTP is stored in plain text
 * by decision (see the migration), so this table must stay access-restricted.
 */
class FcOtpLogger
{
    public const TABLE = 'fc_otp_logs';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED = 'skipped';

    private ?bool $tableExists = null;

    /**
     * @param  array<string, mixed>  $row  request_id, registration_pk, purpose, channel, recipient,
     *         otp, otp_expires_at, subject, message, status, http_status, provider_ref, error_message
     */
    public function record(array $row): void
    {
        try {
            if (! $this->tableExists()) {
                return;
            }

            $channel = (string) ($row['channel'] ?? '');
            $template = config('gupshup.templates.'.($row['purpose'] ?? ''));

            DB::table(self::TABLE)->insert([
                'request_id' => (string) $row['request_id'],
                'registration_pk' => $row['registration_pk'] ?? null,
                'purpose' => (string) $row['purpose'],
                'dlt_name' => $channel === 'sms' && is_array($template) ? ($template['dlt_name'] ?? null) : null,
                'dlt_template_id' => $channel === 'sms' && is_array($template) ? ($template['dlt_template_id'] ?? null) : null,
                'channel' => $channel,
                'sender' => $this->cut($channel === 'sms' ? config('gupshup.mask') : $this->emailFrom(), 191),
                'sender_account' => $this->cut($channel === 'sms' ? config('gupshup.userid') : $this->smtpAccount(), 191),
                'recipient' => $this->cut($row['recipient'] ?? null, 191),
                'otp' => $this->cut($row['otp'] ?? null, 10),
                'otp_expires_at' => $row['otp_expires_at'] ?? null,
                'subject' => $this->cut($row['subject'] ?? null, 255),
                'message' => $row['message'] ?? null,
                'status' => (string) $row['status'],
                'http_status' => $row['http_status'] ?? null,
                'provider_ref' => $this->cut($row['provider_ref'] ?? null, 191),
                'error_message' => $this->cut($row['error_message'] ?? null, 500),
                'ip_address' => $this->cut(request()?->ip(), 45),
                'user_agent' => $this->cut(request()?->userAgent(), 255),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Never log $e->getMessage(): a QueryException message carries the SQL with
            // every bound value filled in, i.e. the OTP, recipient and message body.
            Log::error('FcOtpLogger: could not record OTP log row.', [
                'error' => get_class($e),
                'code' => $e->getCode(),
                'purpose' => $row['purpose'] ?? null,
                'channel' => $row['channel'] ?? null,
                'registration_pk' => $row['registration_pk'] ?? null,
            ]);
        }
    }

    private function tableExists(): bool
    {
        return $this->tableExists ??= Schema::hasTable(self::TABLE);
    }

    private function emailFrom(): string
    {
        return (string) (config('mail.from.address') ?: 'no-reply@lbsnaa.gov.in');
    }

    private function smtpAccount(): ?string
    {
        $account = config('mail.mailers.'.config('mail.default').'.username');

        return filled($account) ? (string) $account : null;
    }

    private function cut(mixed $value, int $max): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
