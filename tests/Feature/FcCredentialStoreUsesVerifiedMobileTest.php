<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * POST /fc/store-credentials must stage credentials only on the roster row whose
 * mobile the OTP step verified (session fc_user_mobile). It used to trust the
 * hidden reg_mobile field, so anyone could set a username/password on any
 * candidate's row without an OTP.
 *
 * Nothing leaves the machine: array mailer + log SMS driver, dummy 900000xxxx numbers.
 */
class FcCredentialStoreUsesVerifiedMobileTest extends TestCase
{
    use RollsBackAgainstAppDatabase {
        setUp as openRollbackTransaction;
    }

    private const VERIFIED = '9000000101';
    private const VICTIM = '9000000102';

    protected function setUp(): void
    {
        $this->openRollbackTransaction();

        config(['mail.default' => 'array', 'gupshup.driver' => 'log']);

        // application_type NULL = fresh application, so the roster guard does not block either row.
        foreach ([self::VERIFIED, self::VICTIM] as $mobile) {
            DB::table('fc_registration_master')->where('contact_no', $mobile)->delete();
            DB::table('fc_registration_master')->insert(['contact_no' => $mobile, 'web_auth' => 'WA'.$mobile]);
        }
    }

    private function row(string $mobile): object
    {
        return DB::table('fc_registration_master')->where('contact_no', $mobile)->first();
    }

    private function payload(string $postedMobile): array
    {
        return [
            'reg_name' => 'cred.guard.test',
            'reg_mobile' => $postedMobile,
            'reg_password' => 'Sargam@2026',
            'reg_confirm_password' => 'Sargam@2026',
        ];
    }

    public function test_without_a_verified_session_it_redirects_to_otp_and_writes_nothing(): void
    {
        $this->post(route('credential.registration.store'), $this->payload(self::VICTIM))
            ->assertRedirect(route('verify.authindex'))
            ->assertSessionHasErrors('reg_mobile');

        $this->assertNull($this->row(self::VICTIM)->user_id);
        $this->assertNull($this->row(self::VICTIM)->password);
    }

    public function test_a_posted_mobile_cannot_redirect_the_write_to_another_candidate(): void
    {
        $this->withSession(['fc_user_mobile' => self::VERIFIED])
            ->post(route('credential.registration.store'), $this->payload(self::VICTIM))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $victim = $this->row(self::VICTIM);
        $this->assertNull($victim->user_id, 'victim row must not receive the posted credentials');
        $this->assertNull($victim->password);

        $verified = $this->row(self::VERIFIED);
        $this->assertSame('cred.guard.test', $verified->user_id);
        $this->assertTrue(Hash::check('Sargam@2026', $verified->password));
    }
}
