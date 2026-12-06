<?php

namespace Tests\Feature\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Election Rules take a course's societies and their positions from Club/ Society
 * Programme Mapping and Role Programme Mapping. This seeds the mappings of the
 * 100th FC order (BRD section 4) for a course, so a set-up built from them is the
 * familiar one: Officers' Mess 8, Society for Social Service 8, House Journal
 * Society 4, Alumni Association 4.
 *
 * Needs the club_society_master table; creates the role and mapping tables if the
 * test has not.
 */
trait SeedsDefaultClubMapping
{
    /** @var array<string, array<string, int>> society => role => Number of Post */
    private static array $defaultClubMapping = [
        "Officers' Mess"             => ['President (PMC)' => 1, 'Secretary' => 1, 'Treasurer' => 1, 'Member' => 5],
        'Society for Social Service' => ['Secretary' => 1, 'Member' => 7],
        'House Journal Society'      => ['Secretary' => 1, 'Member' => 3],
        'Alumni Association'         => ['Coordinator' => 1, 'Member' => 3],
    ];

    protected function seedDefaultClubMapping(int $coursePk, ?array $only = null): void
    {
        foreach ([
            'club_society_role_master'            => '2026_09_07_000003_create_club_society_role_master_table.php',
            'club_society_programme_mapping'      => '2026_09_07_000005_create_club_society_programme_mapping_table.php',
            'club_society_role_programme_mapping' => '2026_09_07_000007_create_club_society_role_programme_mapping_table.php',
        ] as $table => $file) {
            if (! Schema::hasTable($table)) {
                (include database_path('migrations/society/'.$file))->up();
            }
        }

        foreach (self::$defaultClubMapping as $club => $roles) {
            if ($only !== null && ! in_array($club, $only, true)) {
                continue;
            }

            $clubPk = DB::table('club_society_master')->where('club_society_name', $club)->value('pk')
                ?? DB::table('club_society_master')->insertGetId(['club_society_name' => $club, 'active_inactive' => 1], 'pk');

            DB::table('club_society_programme_mapping')->insert([
                'course_master_pk' => $coursePk, 'club_society_master_pk' => $clubPk, 'active_inactive' => 1,
            ]);

            foreach ($roles as $role => $posts) {
                $rolePk = DB::table('club_society_role_master')->where('club_society_role_name', $role)->value('pk')
                    ?? DB::table('club_society_role_master')->insertGetId(['club_society_role_name' => $role, 'active_inactive' => 1], 'pk');

                DB::table('club_society_role_programme_mapping')->insert([
                    'course_master_pk'            => $coursePk,
                    'club_society_master_pk'      => $clubPk,
                    'club_society_role_master_pk' => $rolePk,
                    'number_of_post'              => $posts,
                    'active_inactive'             => 1,
                ]);
            }
        }
    }
}
