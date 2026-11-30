<?php

namespace Tests\Feature;

use App\Services\FC\FcOtpService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * FC forgot password (/fc/verify-web-auth then /fc/password-reset) must reset only the
 * candidate whose mobile + Web Auth code was verified. It used to update every
 * user_credentials row sharing the mobile number (796 shared numbers on testsargam9,
 * 48 of them shared with a staff account) and report the first such row's user name.
 *
 * Nothing leaves the machine: array mailer + log SMS driver, dummy 900000xxxx number.
 */
class FcPasswordResetTargetsVerifiedAccountTest extends TestCase
{
    use RollsBackAgainstAppDatabase {
        setUp as openRollbackTransaction;
    }

    private const MOBILE = '9000000201';
    private const WEB_AUTH = 'WA-RESET-TEST';
    private const NEW_PASSWORD = 'NewPass#2026';

    protected function setUp(): void
    {
        $this->openRollbackTransaction();
        config(['mail.default' => 'array', 'gupshup.driver' => 'log']);

        DB::table('fc_registration_master')->where('contact_no', self::MOBILE)->delete();
        DB::table('user_credentials')->where('mobile_no', self::MOBILE)->delete();
    }

    private function roster(?string $userId): int
    {
        return (int) DB::table('fc_registration_master')->insertGetId([
            'contact_no' => self::MOBILE,
            'web_auth' => self::WEB_AUTH,
            'user_id' => $userId,
            'password' => $userId ? Hash::make('OldCand@123') : null,
        ]);
    }

    private function credential(string $userName, ?string $category): void
    {
        DB::table('user_credentials')->insert([
            'user_name' => $userName,
            'mobile_no' => self::MOBILE,
            'jbp_password' => Hash::make('Unchanged@123'),
            'user_category' => $category,
        ]);
    }

    private function jbp(string $userName): string
    {
        return (string) DB::table('user_credentials')->where('user_name', $userName)->value('jbp_password');
    }

    private function resetWithOtp(): \Illuminate\Testing\TestResponse
    {
        app(FcOtpService::class)->put('forgot_password', self::MOBILE, '123456');

        return $this->post(route('fc.password.reset'), [
            'mobile_number' => self::MOBILE,
            'web_auth' => self::WEB_AUTH,
            'otp' => '123456',
            'new_password' => self::NEW_PASSWORD,
            'confirm_password' => self::NEW_PASSWORD,
        ]);
    }

    public function test_reset_changes_the_candidate_and_their_migrated_login_but_not_a_staff_account_on_the_same_mobile(): void
    {
        $pk = $this->roster('reset.cand');
        $this->credential('reset.cand', null);          // the candidate's migrated main login
        $this->credential('reset.staff.shared', 'E');   // a staff account that shares the number

        $this->postJson(route('fc.verify_web_auth'), ['mobile_number' => self::MOBILE, 'web_auth' => self::WEB_AUTH])
            ->assertOk()
            ->assertJson(['success' => true, 'user_name' => 'reset.cand']);

        $this->resetWithOtp()->assertRedirect()->assertSessionHasNoErrors();

        $roster = DB::table('fc_registration_master')->where('pk', $pk)->value('password');
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $roster), 'staged FC password updated');
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $this->jbp('reset.cand')), 'own migrated login updated');
        $this->assertTrue(Hash::check('Unchanged@123', $this->jbp('reset.staff.shared')), 'staff account on the same mobile untouched');
    }

    public function test_a_staged_candidate_with_no_user_credentials_row_can_reset(): void
    {
        $pk = $this->roster('reset.staged');

        $this->postJson(route('fc.verify_web_auth'), ['mobile_number' => self::MOBILE, 'web_auth' => self::WEB_AUTH])
            ->assertJson(['success' => true, 'user_name' => 'reset.staged']);
        $this->resetWithOtp()->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, DB::table('fc_registration_master')->where('pk', $pk)->value('password')));
    }

    public function test_reset_without_a_verified_record_is_refused_and_keeps_the_otp(): void
    {
        $pk = $this->roster('reset.cand');
        $this->credential('reset.staff.shared', 'E');

        // OTP planted directly, no verify-web-auth call in this session.
        $this->resetWithOtp()->assertSessionHasErrors('otp');

        $this->assertTrue(Hash::check('OldCand@123', DB::table('fc_registration_master')->where('pk', $pk)->value('password')));
        $this->assertTrue(Hash::check('Unchanged@123', $this->jbp('reset.staff.shared')));
        $this->assertTrue(app(FcOtpService::class)->hasPending('forgot_password', self::MOBILE), 'refusal must not consume the OTP');
    }

    public function test_a_registration_without_credentials_gets_a_clear_message_and_no_otp(): void
    {
        $this->roster(null);
        $this->credential('reset.staff.shared', 'E');

        $this->postJson(route('fc.verify_web_auth'), ['mobile_number' => self::MOBILE, 'web_auth' => self::WEB_AUTH])
            ->assertJson(['success' => false])
            ->assertJsonMissing(['user_name' => 'reset.staff.shared']);

        $this->assertFalse(app(FcOtpService::class)->hasPending('forgot_password', self::MOBILE));
    }
}
