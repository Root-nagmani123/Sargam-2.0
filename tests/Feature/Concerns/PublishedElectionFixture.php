<?php

namespace Tests\Feature\Concerns;

use App\Services\ClubSociety\AppointmentOrderService as Orders;
use App\Services\ClubSociety\DrawService as Draw;
use App\Services\ClubSociety\ElectionSetupService as Setup;
use App\Services\ClubSociety\NominationService as Nominations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

/**
 * A full 101st FC for the Club/ Society Election tests from Phase 3 on: four Houses of
 * 18 OTs, every post nominated (Stewards two over the seats), every staff responsibility
 * set. Stage 1 and the Chief draws keep the nomination order; the Officers' Mess Stage 2
 * order can be fixed through $messOrder. In-memory SQLite built from the module's own
 * migrations; never touches an application database.
 *
 * Call bootElection() from setUp() and shutElection() from tearDown().
 */
trait PublishedElectionFixture
{
    use \Tests\Feature\Concerns\SeedsDefaultClubMapping;

    private const FC = 101;
    private const IT_TA = 590;
    private const SIGNER = 591;

    /**
     * OT slot in a House (1..18) => post. Odd slots are women, except 17 (a man) and
     * 18 (a woman): two Steward nominees below the seat limit, for B-13 replacements.
     */
    private const SLOTS = [
        'Steward'                                   => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 17, 18],
        'Mess Representative'                       => [11, 12],
        'House Journal Society Representative'      => [13],
        'Alumni Association Representative'         => [14],
        'Society for Social Service Representative' => [15, 16],
    ];

    private const HOUSES = ['Nanda Devi', 'Kangchendjunga', 'Namcha Barwa', 'Stok Kangri'];

    /** Figma A1 to A5 (Kangchendjunga): Yash Thakur leaves, Dev Chauhan is next. House no. => slot => [first, last]. */
    private const NAMES = [2 => [2 => ['Yash', 'Thakur'], 17 => ['Dev', 'Chauhan']]];

    private ?string $previousConnection = null;
    /** @var array<string, int> */
    private array $houses = [];
    /** @var array<string, int> */
    private array $posts = [];
    /** @var array<int, int> body pk => DN employee pk */
    private array $dn = [];
    /** Officers' Mess Stage 2 draw order (student pks), set by the test. */
    private array $messOrder = [];

    protected function bootElection(): void
    {
        config(['database.connections.election_probe' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        $this->previousConnection = DB::getDefaultConnection();
        DB::setDefaultConnection('election_probe');
        $this->createAppTables();

        foreach ([
            '2026_09_07_000001_create_club_society_master_table.php',
            '2026_12_03_000015_create_election_setup_tables.php',
            '2026_12_04_000017_create_election_nomination_tables.php',
            '2026_12_04_000020_create_election_draw_tables.php',
            '2026_12_04_000022_create_appointment_order_tables.php',
            '2026_12_04_000023_add_change_details_to_office_bearer_change.php',
            '2026_12_04_000024_add_source_course_to_office_bearer_change.php',
            '2026_12_10_000031_create_election_meeting_schedule_table.php',
        ] as $file) {
            (include database_path('migrations/society/'.$file))->up();
        }

        $this->withoutMiddleware();
        view()->share('errors', new ViewErrorBag());
        $this->stubLayout();
        Storage::fake('private');
        $this->seedCourse();

        Draw::$shuffler = function (array $pks, object $post, string $stage) {
            if ($stage === Draw::STAGE2 && $post->title === "Officers' Mess" && $this->messOrder) {
                return $this->messOrder;
            }

            return $pks;
        };
    }

    protected function shutElection(): void
    {
        Draw::$shuffler = null;
        DB::purge('election_probe');
        DB::setDefaultConnection($this->previousConnection);
    }

    // ---- helpers ------------------------------------------------------------------

    private static function ot(int $house, int $slot): int
    {
        return 3000 + $house * 100 + $slot;
    }

    private function meta(int $bodyPk): array
    {
        return ['venue' => 'Ambedkar Hall', 'run_at' => '2026-08-28T11:00', 'run_by' => self::IT_TA, 'witness' => $this->dn[$bodyPk]];
    }

    private function body(string $name): object
    {
        return Setup::bodies(self::FC)->firstWhere('name', $name);
    }

    /** Nominate every OT for its post, close the window, then run Stage 1 and the Chief draw in every House. */
    private function drawHouses(): void
    {
        $this->travelTo(Carbon::parse('2026-08-26 12:00', 'Asia/Kolkata'));
        foreach (array_values($this->houses) as $h => $housePk) {
            foreach (self::SLOTS as $title => $slots) {
                foreach ($slots as $slot) {
                    Nominations::nominateSelf(self::ot($h + 1, $slot), self::FC, $this->posts[$title]);
                }
            }
        }
        $this->travelTo(Carbon::parse('2026-08-28 10:00', 'Asia/Kolkata'));

        foreach ($this->houses as $name => $housePk) {
            $meta = $this->meta((int) $this->body($name)->pk);
            Draw::runStage1(self::FC, $housePk, $meta, 1);
            Draw::runChief(self::FC, $housePk, $meta, 1);
        }
    }

    private function drawSocieties(): void
    {
        foreach (Draw::societies(self::FC) as $body) {
            Draw::runStage2(self::FC, (int) $body->pk, $this->meta((int) $body->pk), 1);
        }
    }

    private function saveOrder(): object
    {
        return Orders::saveDraft(self::FC, [
            'order_no'           => 'A-50/21/2026-ADM',
            'order_date'         => '2026-09-01',
            'signed_by'          => self::SIGNER,
            'signer_designation' => 'Deputy Director & I/c Establishment',
            'intro'              => 'The Director is pleased to appoint the following office bearers.',
        ], 1);
    }

    private function refused(callable $call, string $contains): void
    {
        try {
            $call();
        } catch (ValidationException $e) {
            $this->assertStringContainsString($contains, implode(' ', $e->validator->errors()->all()));

            return;
        }
        $this->fail("Expected a refusal containing \"{$contains}\".");
    }


    // ---- fixture ------------------------------------------------------------------------

    private function seedCourse(): void
    {
        DB::table('course_master')->insert(['pk' => self::FC, 'course_name' => '101st Foundation Course', 'couse_short_name' => '101st FC', 'start_year' => '2026-08-20']);
        DB::table('course_group_type_master')->insert([['pk' => 20, 'type_name' => 'House Group']]);
        DB::table('club_society_master')->insert(['pk' => 7, 'club_society_name' => "Officers' Mess", 'active_inactive' => 1]);
        $this->seedDefaultClubMapping(self::FC);
        DB::table('employee_master')->insert([
            ['pk' => self::IT_TA, 'first_name' => 'Mohan', 'last_name' => 'Lal'],
            ['pk' => self::SIGNER, 'first_name' => 'Anita', 'last_name' => 'Rawat'],
        ]);

        foreach (self::HOUSES as $h => $name) {
            $housePk = (int) DB::table('group_type_master_course_master_map')->insertGetId(['type_name' => 20, 'group_name' => $name, 'course_name' => self::FC]);
            $this->houses[$name] = $housePk;
            for ($slot = 1; $slot <= 18; $slot++) {
                $pk = self::ot($h + 1, $slot);
                [$first, $last] = self::NAMES[$h + 1][$slot] ?? ["Ot{$pk}", 'House' . ($h + 1)];
                $female = $slot === 18 || ($slot !== 17 && $slot % 2 === 1);
                DB::table('student_master')->insert([
                    'pk' => $pk, 'first_name' => $first, 'last_name' => $last, 'generated_OT_code' => chr(65 + $h) . str_pad((string) $slot, 2, '0', STR_PAD_LEFT),
                    'gender' => $female ? 'Female' : 'Male', 'email' => "ot{$pk}@example.test", 'contact_no' => '98' . $pk,
                ]);
                DB::table('student_course_group_map')->insert(['student_master_pk' => $pk, 'group_type_master_course_master_map_pk' => $housePk]);
            }
        }

        Setup::createDefaults(self::FC, 1);
        DB::table('election_rule')->where('course_master_pk', self::FC)->update([
            'nomination_open_at'  => '2026-08-25 09:00:00',
            'nomination_close_at' => '2026-08-27 22:30:00',
        ]);
        $this->posts = Setup::posts(self::FC)->pluck('pk', 'title')->map(fn ($p) => (int) $p)->all();

        // One employee per staff responsibility (23); the DN of each body witnesses its draws.
        $staff = [];
        $next = 600;
        foreach (Setup::responsibilities(self::FC) as $bodyPk => $resps) {
            foreach (collect($resps)->where('person_type', 'STAFF') as $r) {
                DB::table('employee_master')->insert(['pk' => $next, 'first_name' => 'Staff', 'last_name' => (string) $next, 'officalemail' => "s{$next}@example.test", 'mobile' => '97' . $next]);
                $staff[(int) $r->pk] = $next;
                if ($r->title === "Director's Nominee") {
                    $this->dn[(int) $bodyPk] = $next;
                }
                $next++;
            }
        }
        $this->assertCount(23, $staff);
        Setup::saveStaff(self::FC, $staff, 1);
    }

    private function createAppTables(): void
    {
        Schema::create('course_master', function ($t) {
            $t->increments('pk');
            $t->string('course_name')->nullable();
            $t->string('couse_short_name')->nullable();
            $t->date('start_year')->nullable();
            $t->date('end_date')->nullable();
            $t->integer('active_inactive')->default(1);
        });
        Schema::create('course_group_type_master', function ($t) {
            $t->increments('pk');
            $t->string('type_name');
        });
        Schema::create('group_type_master_course_master_map', function ($t) {
            $t->increments('pk');
            $t->integer('type_name');
            $t->string('group_name');
            $t->integer('course_name');
            $t->integer('active_inactive')->default(1);
        });
        Schema::create('student_master', function ($t) {
            $t->increments('pk');
            $t->string('first_name')->nullable();
            $t->string('middle_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('generated_OT_code')->nullable();
            $t->string('photo_path')->nullable();
            $t->string('gender')->nullable();
            $t->string('email')->nullable();
            $t->string('contact_no')->nullable();
        });
        Schema::create('student_course_group_map', function ($t) {
            $t->increments('pk');
            $t->integer('student_master_pk');
            $t->integer('group_type_master_course_master_map_pk');
            $t->integer('active_inactive')->default(1);
        });
        Schema::create('employee_master', function ($t) {
            $t->increments('pk');
            $t->string('first_name')->nullable();
            $t->string('middle_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('emp_id')->nullable();
            $t->string('email')->nullable();
            $t->string('officalemail')->nullable();
            $t->string('mobile')->nullable();
            $t->string('profile_picture')->nullable();
            $t->integer('status')->default(1);
        });
        Schema::create('notices_notification', function ($t) {
            $t->increments('pk');
            $t->string('notice_title');
            $t->text('description')->nullable();
            $t->string('notice_type')->nullable();
            $t->date('display_date')->nullable();
            $t->date('expiry_date')->nullable();
            $t->string('document')->nullable();
            $t->string('target_audience')->nullable();
            $t->string('audience_mode')->nullable();
            $t->integer('course_master_pk')->nullable();
            $t->integer('department_master_pk')->nullable();
            $t->integer('group_type_map_pk')->nullable();
            $t->integer('created_by');
            $t->integer('active_inactive')->default(1);
            $t->timestamp('bell_sent_at')->nullable();
            $t->timestamps();
        });
        Schema::create('user_credentials', function ($t) {
            $t->increments('pk');
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
        });
        foreach (['roles', 'permissions'] as $name) {
            Schema::create($name, function ($t) {
                $t->increments('id');
                $t->string('name');
                $t->string('guard_name')->default('web');
                $t->timestamps();
            });
        }
        Schema::create('model_has_roles', function ($t) {
            $t->integer('role_id');
            $t->string('model_type');
            $t->integer('model_id');
        });
        Schema::create('model_has_permissions', function ($t) {
            $t->integer('permission_id');
            $t->string('model_type');
            $t->integer('model_id');
        });
        Schema::create('role_has_permissions', function ($t) {
            $t->integer('permission_id');
            $t->integer('role_id');
        });
        Schema::create('student_master_course__map', function ($t) {
            $t->increments('pk');
            $t->integer('student_master_pk');
            $t->integer('course_master_pk');
            $t->integer('active_inactive')->default(1);
        });
        Schema::create('sidebar_categories', function ($t) {
            $t->increments('id');
            $t->string('icon')->nullable();
            $t->string('name');
            $t->string('slug');
            $t->integer('is_active')->default(1);
            $t->integer('order')->default(0);
            $t->timestamp('deleted_at')->nullable();
        });
        Schema::create('notifications', function ($t) {
            $t->increments('pk');
            $t->integer('sender_user_id')->nullable();
            $t->integer('receiver_user_id');
            $t->string('type')->nullable();
            $t->string('module_name')->nullable();
            $t->integer('reference_pk')->nullable();
            $t->string('title')->nullable();
            $t->text('message')->nullable();
            $t->integer('is_read')->default(0);
            $t->timestamp('created_at')->nullable();
        });
    }

    /** The real admin layout needs the sidebar tables; render only the screen. */
    private function stubLayout(): void
    {
        $dir = storage_path('framework/testing/appointment-order-views');
        @mkdir("{$dir}/admin/layouts", 0777, true);
        file_put_contents("{$dir}/admin/layouts/master.blade.php", "@yield('setup_content') @stack('scripts')");
        view()->getFinder()->prependLocation($dir);
        view()->getFinder()->flush();
    }
}
