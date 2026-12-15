<?php

namespace Tests\Feature;

use App\Services\FC\FcMigrateStudentsExportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Migrate Students → "Migrated" tab must count trainees, not their duplicate roster rows.
 *
 * Some candidates are on fc_registration_master twice (e.g. a CSE service and IFS(AIS)).
 * Production cleared the username on the duplicate row; it then matched the trainee's login
 * only by mobile/email and was counted as a second migrated row (FC-101 2026: 650 vs 641).
 *
 * Runs in its own process: matchedRosterPks() memoises the match set in a static variable.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class MigratedTabDuplicateRosterTest extends TestCase
{
    use DatabaseTransactions;

    private const LOGIN = 'zz_dup_roster_login';
    private const EMAIL = 'zz.dup.roster@example.test';
    private const MOBILE = '9990022233';

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['fc_registration_master', 'user_credentials'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("$t is absent in this environment.");
            }
        }
        config(['fc.migrate_match_cache_ttl' => 0]);
    }

    public function test_a_duplicate_roster_row_without_username_is_not_counted_as_migrated(): void
    {
        DB::table('user_credentials')->insert([
            'user_name' => self::LOGIN, 'user_category' => 'S',
            'email_id' => self::EMAIL, 'mobile_no' => self::MOBILE,
        ]);

        // The trainee's real roster row (migrated) and their duplicate row with no username.
        $real = DB::table('fc_registration_master')->insertGetId([
            'user_id' => self::LOGIN, 'email' => self::EMAIL, 'contact_no' => self::MOBILE, 'is_registered' => 1,
        ]);
        $duplicate = DB::table('fc_registration_master')->insertGetId([
            'user_id' => null, 'email' => self::EMAIL, 'contact_no' => self::MOBILE, 'is_registered' => 0,
        ]);
        $blankLogin = DB::table('fc_registration_master')->insertGetId([
            'user_id' => '  ', 'email' => self::EMAIL, 'contact_no' => self::MOBILE, 'is_registered' => 0,
        ]);

        $service = app(FcMigrateStudentsExportService::class);
        $request = Request::create('/', 'GET', ['filter_search' => self::EMAIL]);

        $migrated = $service->migratedQuery($request)->pluck('r.pk')->map(fn ($v) => (int) $v)->all();
        $eligible = $service->eligibleQuery($request)->pluck('r.pk')->map(fn ($v) => (int) $v)->all();

        $this->assertSame([$real], $migrated, 'Only the roster row that carries the login is migrated.');
        $this->assertNotContains($duplicate, $eligible, 'A duplicate must not be offered for migration either.');
        $this->assertNotContains($blankLogin, $eligible);
        $this->assertSame(1, $service->tabCounts($request)['migrated']);
    }
}
