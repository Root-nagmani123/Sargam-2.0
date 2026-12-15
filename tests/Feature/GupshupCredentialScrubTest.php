<?php

namespace Tests\Feature;

use App\Services\Messaging\GupshupSmsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * A network-level Gupshup failure must not leak secrets into laravel.log or into
 * fc_otp_logs.error_message. The transport error's text carries the full request URL,
 * whose query string holds the gateway password (password=) and the rendered SMS
 * (msg=: an OTP, or a participant's new portal password). No database and no network:
 * the HTTP client is faked to throw with the real request URL, as cURL does.
 */
class GupshupCredentialScrubTest extends TestCase
{
    private const GATEWAY_PASSWORD = 'Pw!Marker#2026';

    private const USER_PASSWORD = 'UsrPw#77xy';

    private const OTP = '482913';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'gupshup.driver' => 'gupshup',
            'gupshup.userid' => 'test-user',
            'gupshup.password' => self::GATEWAY_PASSWORD,
            'gupshup.mask' => 'LBSNAA',
        ]);

        Http::fake(fn ($request) => throw new ConnectionException(
            'cURL error 52: Empty reply from server for '.$request->url()
        ));
        Log::spy();
    }

    public function test_an_otp_send_failure_leaks_neither_the_gateway_password_nor_the_otp(): void
    {
        $sms = new GupshupSmsService();
        $this->assertFalse($sms->send('9000000009', 'Your OTP is '.self::OTP, '1477178461231145722'));

        $this->assertScrubbed((string) $sms->lastResult()['error'], [self::GATEWAY_PASSWORD, self::OTP]);
        $this->assertLogScrubbed([self::GATEWAY_PASSWORD, self::OTP]);
    }

    public function test_a_credentials_sms_failure_does_not_leak_the_participants_password(): void
    {
        $sms = new GupshupSmsService();
        $sent = $sms->sendTemplate('credentials_created', '9000000009', [
            'Participant_Name' => 'Test Candidate',
            'Programme_Name' => 'FC',
            'Registration_ID' => 'FC2026TEST',
            'Password' => self::USER_PASSWORD,
            'Portal_Link' => 'https://example.com/login',
            'Institute_Name' => 'LBSNAA',
        ]);
        $this->assertFalse($sent);

        $this->assertScrubbed((string) $sms->lastResult()['error'], [self::GATEWAY_PASSWORD, self::USER_PASSWORD]);
        $this->assertLogScrubbed([self::GATEWAY_PASSWORD, self::USER_PASSWORD]);
    }

    /** @param  array<int, string>  $secrets */
    private function assertScrubbed(string $error, array $secrets): void
    {
        $this->assertStringContainsString('Empty reply from server', $error);
        $this->assertStringContainsString('[query removed]', $error);
        $this->assertStringNotContainsString('msg=', $error);
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $error);
            $this->assertStringNotContainsString(rawurlencode($secret), $error);
            $this->assertStringNotContainsString(urlencode($secret), $error);
        }
    }

    /** @param  array<int, string>  $secrets */
    private function assertLogScrubbed(array $secrets): void
    {
        Log::shouldHaveReceived('error')->withArgs(function (string $message, array $context = []) use ($secrets) {
            if ($message !== 'GupshupSmsService: send failed.') {
                return false;
            }
            $logged = json_encode($context, JSON_UNESCAPED_SLASHES);
            foreach ($secrets as $secret) {
                foreach ([$secret, rawurlencode($secret), urlencode($secret)] as $form) {
                    if (str_contains($logged, $form)) {
                        return false;
                    }
                }
            }

            return ! str_contains($logged, 'msg=');
        })->once();
    }
}
