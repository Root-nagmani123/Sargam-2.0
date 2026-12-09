<?php

namespace Tests\Feature;

use App\Services\FC\FcNotifyService;
use App\Services\FC\FcOtpLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * FC OTPs (A1 / A4 / A5) write one fc_otp_logs row per channel. Nothing leaves the
 * machine: mail uses the array mailer (phpunit.xml), SMS the log driver or Http::fake,
 * and every address is a dummy @example.com one.
 */
class FcOtpLogTest extends TestCase
{
    use RollsBackAgainstAppDatabase {
        setUp as openRollbackTransaction;
    }

    protected function setUp(): void
    {
        $this->openRollbackTransaction();

        if (! Schema::hasTable(FcOtpLogger::TABLE)) {
            $this->markTestSkipped('fc_otp_logs missing: run the 2026_11_29_000001 migration');
        }

        config([
            'mail.default' => 'array',
            'gupshup.driver' => 'log',
        ]);
    }

    public function test_registration_otp_logs_sms_and_email_with_the_otp(): void
    {
        $result = app(FcNotifyService::class)->registrationOtp(
            '9000000001', 'Test Candidate', 'Foundation Course', null, 'otp.test@example.com'
        );

        $rows = DB::table(FcOtpLogger::TABLE)->where('recipient', 'like', '%9000000001')
            ->orWhere('recipient', 'otp.test@example.com')->get()->keyBy('channel');

        $this->assertTrue($result['sent']);
        $this->assertCount(2, $rows);
        $this->assertSame($rows['sms']->request_id, $rows['email']->request_id);

        $sms = $rows['sms'];
        $this->assertSame('registration_otp', $sms->purpose);
        $this->assertSame('sent', $sms->status);
        $this->assertSame('919000000001', $sms->recipient);
        $this->assertSame($result['otp'], $sms->otp);
        $this->assertStringContainsString($result['otp'], $sms->message);
        $this->assertSame('FC-REG1', $sms->dlt_name);
        $this->assertSame((string) config('gupshup.templates.registration_otp.dlt_template_id'), $sms->dlt_template_id);
        $this->assertSame((string) config('gupshup.mask'), $sms->sender);
        $this->assertNotNull($sms->otp_expires_at);

        $email = $rows['email'];
        $this->assertSame('sent', $email->status);
        $this->assertSame($result['otp'], $email->otp);
        $this->assertNotEmpty($email->subject);
        $this->assertStringContainsString($result['otp'], $email->message);
        $this->assertNotEmpty($email->provider_ref, 'email Message-ID');
        $this->assertNull($email->dlt_name);
    }

    public function test_a_missing_email_is_logged_as_skipped(): void
    {
        $code = app(FcNotifyService::class)->forgotPasswordOtp('9000000002', 'Test Candidate', null, null);

        $rows = DB::table(FcOtpLogger::TABLE)->where('otp', $code)->where('purpose', 'forgot_password_otp')
            ->get()->keyBy('channel');

        $this->assertSame('sent', $rows['sms']->status);
        $this->assertSame('FC-PF', $rows['sms']->dlt_name);
        $this->assertSame('skipped', $rows['email']->status);
        $this->assertNull($rows['email']->recipient);
        $this->assertSame('No valid email on the registration.', $rows['email']->error_message);
    }

    public function test_a_rejected_sms_is_logged_as_failed_with_the_gateway_reply(): void
    {
        config([
            'gupshup.driver' => 'gupshup',
            'gupshup.userid' => 'test-user',
            'gupshup.password' => 'test-pass',
            'gupshup.mask' => 'LBSNAA',
        ]);
        Http::fake(['*' => Http::response('error | 175 | Invalid template', 200)]);

        $code = app(FcNotifyService::class)->passwordChangeOtp('9000000003', 'Test Candidate', null, 'otp.change@example.com');

        $sms = DB::table(FcOtpLogger::TABLE)->where('otp', $code)->where('channel', 'sms')->first();

        $this->assertSame('password_change_otp', $sms->purpose);
        $this->assertSame('FC-PCOTP', $sms->dlt_name);
        $this->assertSame('failed', $sms->status);
        $this->assertSame(200, (int) $sms->http_status);
        $this->assertStringContainsString('Invalid template', $sms->error_message);
        $this->assertNull($sms->provider_ref);
        $this->assertSame('test-user', $sms->sender_account);
    }

    public function test_the_send_otp_route_still_works_and_the_logged_otp_verifies(): void
    {
        $pk = DB::table('fc_registration_master')->insertGetId([
            'contact_no' => '9000000005',
            'web_auth' => 'OTPLOG@1',
            'email' => 'otp.route@example.com',
            'display_name' => 'Route Test',
        ]);

        $this->postJson(route('registration.send_otp'), [
            'reg_mobile' => '9000000005',
            'reg_web_code' => 'OTPLOG@1',
        ])->assertOk()->assertJson(['success' => true]);

        $rows = DB::table(FcOtpLogger::TABLE)->where('registration_pk', $pk)->get()->keyBy('channel');

        $this->assertSame('sent', $rows['sms']->status);
        $this->assertSame('sent', $rows['email']->status);
        $this->assertSame('otp.route@example.com', $rows['email']->recipient);
        $this->assertTrue(app(\App\Services\FC\FcOtpService::class)->verify('registration', '9000000005', $rows['sms']->otp));
    }

    public function test_a_successful_gupshup_send_keeps_the_message_id(): void
    {
        config([
            'gupshup.driver' => 'gupshup',
            'gupshup.userid' => 'test-user',
            'gupshup.password' => 'test-pass',
            'gupshup.mask' => 'LBSNAA',
        ]);
        Http::fake(['*' => Http::response('success | 919000000004 | 5842216834353766517-395736890418058867', 200)]);

        $code = app(FcNotifyService::class)->forgotPasswordOtp('9000000004', 'Test Candidate', null, 'otp.forgot@example.com');

        $sms = DB::table(FcOtpLogger::TABLE)->where('otp', $code)->where('channel', 'sms')->first();

        $this->assertSame('sent', $sms->status);
        $this->assertSame('5842216834353766517-395736890418058867', $sms->provider_ref);
    }
}
