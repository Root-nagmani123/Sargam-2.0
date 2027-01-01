<?php

namespace Tests\Feature;

use App\Services\FC\FcRosterAuthService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * An FC trainee's staged session (fc_registration_master, App\Services\FC\FcRosterAuthService)
 * ends once the roster password changes, except the session that changed it.
 */
class FcStagedSessionPasswordChangeTest extends TestCase
{
    use RollsBackAgainstAppDatabase {
        setUp as rollbackSetUp;
    }

    private const PROBE = '/__test/fc-staged/whoami';

    protected function setUp(): void
    {
        $this->rollbackSetUp();

        Route::middleware(['web', 'auth'])->get(self::PROBE, fn () => response()->json(['id' => Auth::id()]));
    }

    private function roster(): object
    {
        $roster = DB::table('fc_registration_master')
            ->whereNotNull('user_id')->where('user_id', '!=', '')
            ->whereNotNull('password')->where('password', '!=', '')
            ->orderBy('pk')->first();
        if (! $roster) {
            $this->markTestSkipped('no staged roster row');
        }

        return $roster;
    }

    private function stagedSession(object $roster): array
    {
        return [
            FcRosterAuthService::SESSION_ROSTER_PK => (int) $roster->pk,
            FcRosterAuthService::SESSION_PASSWORD_STAMP => FcRosterAuthService::passwordStamp($roster->password),
        ];
    }

    public function test_a_staged_session_ends_once_its_roster_password_changes(): void
    {
        $roster = $this->roster();
        $session = $this->stagedSession($roster);

        $this->withSession($session)->getJson(self::PROBE)
            ->assertOk()->assertJson(['id' => FcRosterAuthService::stagedUserId((int) $roster->pk)]);

        DB::table('fc_registration_master')->where('pk', $roster->pk)->update(['password' => bcrypt('Changed-1!')]);
        Auth::forgetGuards();
        $this->flushSession();

        $this->withSession($session)->getJson(self::PROBE)->assertUnauthorized();
        $this->assertGuest();
        $this->assertNull(session(FcRosterAuthService::SESSION_ROSTER_PK), 'the staged sign-in is cleared');
    }

    public function test_the_session_that_changed_the_password_stays_signed_in(): void
    {
        $roster = $this->roster();
        session($this->stagedSession($roster));

        $hash = bcrypt('Changed-2!');
        DB::table('fc_registration_master')->where('pk', $roster->pk)->update(['password' => $hash]);
        app(FcRosterAuthService::class)->keepStagedSessionAfterPasswordChange($hash);

        $this->assertTrue(app(FcRosterAuthService::class)->hydrateStagedUserFromSession());
    }

    public function test_keeping_a_session_needs_its_own_roster_row_to_hold_the_new_password(): void
    {
        $roster = $this->roster();
        session($this->stagedSession($roster));

        // Some other roster row was changed, not this session's.
        app(FcRosterAuthService::class)->keepStagedSessionAfterPasswordChange(bcrypt('Not-mine-3!'));

        $this->assertTrue(app(FcRosterAuthService::class)->hydrateStagedUserFromSession(), 'its own password is unchanged');
    }

    public function test_a_session_from_before_the_check_is_stamped_and_kept(): void
    {
        $roster = $this->roster();
        session([FcRosterAuthService::SESSION_ROSTER_PK => (int) $roster->pk]);

        $this->assertTrue(app(FcRosterAuthService::class)->hydrateStagedUserFromSession());
        $this->assertSame(FcRosterAuthService::passwordStamp($roster->password), session(FcRosterAuthService::SESSION_PASSWORD_STAMP));
    }
}
