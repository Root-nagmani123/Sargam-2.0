<?php

namespace Tests\Feature;

use App\Services\Messaging\GupshupSmsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * A network-level Gupshup failure must not leak the gateway password (which travels
 * in the request URL) into laravel.log or into fc_otp_logs.error_message. No database
 * and no network: the HTTP client is faked to throw.
 */
class GupshupCredentialScrubTest extends TestCase
{
    private const MARKER = 'Pw!Marker#2026';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'gupshup.driver' => 'gupshup',
            'gupshup.userid' => 'test-user',
            'gupshup.password' => self::MARKER,
            'gupshup.mask' => 'LBSNAA',
        ]);
    }

    public function test_a_connection_error_does_not_leak_the_password(): void
    {
        $url = 'https://enterprise.smsgupshup.com/GatewayAPI/rest?method=sendMessage'
            .'&userid=test-user&auth_scheme=plain&password='.urlencode(self::MARKER).'&v=1.1';

        Http::fake(fn () => throw new ConnectionException('cURL error 52: Empty reply from server for '.$url));
        Log::spy();

        $sms = new GupshupSmsService();
        $this->assertFalse($sms->send('9000000009', 'Your OTP is 482913', '1477178461231145722'));

        $error = (string) $sms->lastResult()['error'];
        $this->assertStringContainsString('Empty reply from server', $error);
        $this->assertStringNotContainsString(self::MARKER, $error);
        $this->assertStringNotContainsString(urlencode(self::MARKER), $error);
        $this->assertStringContainsString('password=[REDACTED]', $error);

        Log::shouldHaveReceived('error')->withArgs(function (string $message, array $context = []) {
            if ($message !== 'GupshupSmsService: send failed.') {
                return false;
            }
            $logged = json_encode($context);

            return ! str_contains($logged, self::MARKER)
                && ! str_contains($logged, urlencode(self::MARKER));
        })->once();
    }
}
