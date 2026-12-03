<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Master\OfficeBearerController;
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
use Tests\TestCase;

/**
 * Club/ Society Election, Phase 3: Stage 2 (positions per society), the appointment
 * order (BRD Feature A) and the Office Bearers list built on its assignments.
 *
 * A full 101st FC: four Houses of 16 OTs, every post nominated exactly to its seats,
 * every staff responsibility set. Stage 1 and the Chief draws keep the nomination
 * order; Stage 2 of the Officers' Mess uses a fixed order (Figma 10). In-memory
 * SQLite built from the module's own migrations; never touches an application database.
 */
class AppointmentOrderTest extends TestCase
{
    private const FC = 101;
    private const IT_TA = 590;
    private const SIGNER = 591;

    /** OT slot in a House (1..16) => post. Odd slots are women. */
    private const SLOTS = [
        'Steward'                                   => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10],
        'Mess Representative'                       => [11, 12],
        'House Journal Society Representative'      => [13],
        'Alumni Association Representative'         => [14],
        'Society for Social Service Representative' => [15, 16],
    ];

    private const HOUSES = ['Nanda Devi', 'Kangchendjunga', 'Namcha Barwa', 'Stok Kangri'];

    private ?string $previousConnection = null;
    /** @var array<string, int> */
    private array $houses = [];
    /** @var array<string, int> */
    private array $posts = [];
    /** @var array<int, int> body pk => DN employee pk */
    private array $dn = [];
    /** Officers' Mess Stage 2 draw order (student pks), set by the test. */
    private array $messOrder = [];

    protected function setUp(): void
    {
        parent::setUp();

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

    protected function tearDown(): void
    {
        Draw::$shuffler = null;
        DB::purge('election_probe');
        DB::setDefaultConnection($this->previousConnection);

        parent::tearDown();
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

    // ---- Stage 2 ------------------------------------------------------------------

    public function test_stage2_waits_for_every_house_then_the_draw_order_sets_the_position(): void
    {
        $mess = $this->body("Officers' Mess");
        $this->refused(fn () => Draw::runStage2(self::FC, (int) $mess->pk, $this->meta((int) $mess->pk), 1), 'Stage 1');

        $this->drawHouses();

        $members = Draw::stage2Members(self::FC, (int) $mess->pk);
        $this->assertCount(8, $members, 'two Mess Representatives from each of the four Houses');

        $this->messOrder = array_reverse($members->pluck('pk')->map(fn ($p) => (int) $p)->all());
        $this->refused(fn () => Draw::runStage2(self::FC, (int) $mess->pk, ['venue' => 'Ambedkar Hall', 'run_at' => '2026-08-28T11:00', 'run_by' => self::IT_TA, 'witness' => self::IT_TA], 1),
            "Choose the DN or ADN of Officers' Mess");

        $run = Draw::runStage2(self::FC, (int) $mess->pk, $this->meta((int) $mess->pk), 1);
        $this->assertSame('RND-FC101-MS-01', $run->run_code);

        $ranks = DB::table('election_draw_rank')->where('election_draw_run_pk', $run->pk)->orderBy('rank_no')->get();
        $this->assertSame($this->messOrder, $ranks->pluck('student_pk')->map(fn ($p) => (int) $p)->all());
        $this->assertSame(['President (PMC)', 'Secretary', 'Treasurer', 'Member', 'Member', 'Member', 'Member', 'Member'], $ranks->pluck('remark')->all());
        $this->assertSame(['POSITION'], $ranks->pluck('outcome')->unique()->values()->all());
        $this->assertSame($this->posts['Mess Representative'], (int) $ranks[0]->election_post_pk);

        $this->refused(fn () => Draw::runStage2(self::FC, (int) $mess->pk, $this->meta((int) $mess->pk), 1), 'already been run');

        $row = Draw::stage2Overview(self::FC)->firstWhere('pk', $mess->pk);
        $this->assertSame('Done', $row->status);
        $this->assertSame('Ready for Stage 2', Draw::stage2Overview(self::FC)->firstWhere('name', 'Alumni Association')->status);

        $this->get(route('master.election.draw.index', ['course' => self::FC, 'body' => $mess->pk]))
            ->assertOk()
            ->assertSee('RND-FC101-MS-01')
            ->assertSee('President (PMC)');
    }

    // ---- the order ------------------------------------------------------------------

    public function test_the_order_lists_87_office_bearers_in_body_order_and_blocks_until_every_draw_is_run(): void
    {
        $this->drawHouses();
        $this->assertContains("Officers' Mess: Stage 2 has not been run.", Orders::blocking(self::FC));

        $this->drawSocieties();
        $this->assertSame([], Orders::blocking(self::FC));

        $built = Orders::build(self::FC);
        $this->assertSame([64, 23, 0], [$built->ot, $built->staff, $built->vacant]);
        $this->assertSame(87, $built->bodies->sum(fn ($b) => count($b->rows)));
        $this->assertSame(Setup::bodies(self::FC)->pluck('name')->all(), $built->bodies->pluck('name')->all());

        foreach ($built->bodies as $body) {
            $types = collect($body->rows)->pluck('type')->all();
            $this->assertSame($types, collect($types)->sortBy(fn ($t) => $t === 'STAFF' ? 0 : 1)->values()->all(), "{$body->name}: staff first");
        }

        $house = $built->bodies->firstWhere('name', 'Kangchendjunga');
        $ot = collect($house->rows)->where('type', 'OT')->values();
        $this->assertSame('Chief Steward', $ot[0]->responsibility);
        $this->refused(fn () => Orders::publish(self::FC, 1), 'Save the order details');

        $this->get(route('master.election.draw.order.show', ['course' => self::FC]))
            ->assertOk()
            ->assertSee('Preview')
            ->assertSee('87 office bearers: 64 OTs and 23 staff');
    }

    public function test_publishing_locks_the_order_and_the_office_bearers_list_matches_it_row_for_row(): void
    {
        $this->drawHouses();
        $this->drawSocieties();
        $draft = $this->saveOrder();
        $this->assertSame('DRAFT', $draft->status);

        $this->refused(fn () => Orders::saveDraft(self::FC, ['order_no' => 'X', 'order_date' => '2026-02-30', 'signed_by' => self::SIGNER,
            'signer_designation' => 'DD', 'intro' => 'x'], 1), 'date');

        $pdf = Orders::pdf(self::FC, $draft);
        $this->assertStringStartsWith('%PDF', $pdf);

        $built = Orders::build(self::FC);
        $order = Orders::publish(self::FC, 1);

        $this->assertSame('PUBLISHED', $order->status);
        Storage::disk('private')->assertExists($order->pdf_path);
        $this->assertStringStartsWith('%PDF', Storage::disk('private')->get($order->pdf_path));

        $notice = DB::table('notices_notification')->where('pk', $order->notice_pk)->first();
        $this->assertSame(['All', 'all', $order->pdf_path, 'Office order'], [$notice->target_audience, $notice->audience_mode, $notice->document, $notice->notice_type]);

        $this->assertSame(87, DB::table('office_bearer_assignment')->where('course_master_pk', self::FC)->where('status', 'ACTIVE')->count());
        $this->assertSame(0, DB::table('office_bearer_assignment')->where('status', 'DRAFT')->count());
        $this->assertSame(['2026-09-01'], DB::table('office_bearer_assignment')->pluck('start_date')->map(fn ($d) => substr((string) $d, 0, 10))->unique()->values()->all());

        $change = DB::table('office_bearer_change')->where('course_master_pk', self::FC)->get();
        $this->assertCount(1, $change);
        $this->assertSame(['PUBLISH', (int) $order->pk], [$change[0]->change_type, (int) $change[0]->appointment_order_pk]);

        // Locked.
        $this->refused(fn () => $this->saveOrder(), 'can no longer be edited');
        $this->refused(fn () => Orders::publish(self::FC, 1), 'already been published');
        $this->refused(fn () => Setup::saveStaff(self::FC, [], 1), 'The appointment order is published');

        // Office Bearers: the same people, in the same order.
        $expected = $built->bodies->flatMap(fn ($b) => collect($b->rows)->map(fn ($r) => [$b->name, $r->responsibility, $r->name, $r->code]))->values()->all();
        $listed = OfficeBearerController::rows('active', self::FC)
            ->map(fn ($r) => [$r->club_society_name, $r->role_name, $r->officer_bearer_name, $r->ot_code])->values()->all();
        $this->assertCount(87, $listed);
        $this->assertSame($expected, $listed);

        $this->get(route('master.election.draw.order.show', ['course' => self::FC]))
            ->assertOk()
            ->assertSee("This order is published and can't be edited", false)
            ->assertSee('Change History')
            ->assertDontSee('Save details');

        $this->get(route('master.election.draw.order.pdf', ['course' => self::FC]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    // ---- fixture ------------------------------------------------------------------------

    private function seedCourse(): void
    {
        DB::table('course_master')->insert(['pk' => self::FC, 'course_name' => '101st Foundation Course', 'couse_short_name' => '101st FC', 'start_year' => '2026-08-20']);
        DB::table('course_group_type_master')->insert([['pk' => 20, 'type_name' => 'House Group']]);
        DB::table('club_society_master')->insert(['pk' => 7, 'club_society_name' => "Officers' Mess", 'active_inactive' => 1]);
        DB::table('employee_master')->insert([
            ['pk' => self::IT_TA, 'first_name' => 'Mohan', 'last_name' => 'Lal'],
            ['pk' => self::SIGNER, 'first_name' => 'Anita', 'last_name' => 'Rawat'],
        ]);

        foreach (self::HOUSES as $h => $name) {
            $housePk = (int) DB::table('group_type_master_course_master_map')->insertGetId(['type_name' => 20, 'group_name' => $name, 'course_name' => self::FC]);
            $this->houses[$name] = $housePk;
            for ($slot = 1; $slot <= 16; $slot++) {
                $pk = self::ot($h + 1, $slot);
                DB::table('student_master')->insert([
                    'pk' => $pk, 'first_name' => "Ot{$pk}", 'last_name' => 'House' . ($h + 1), 'generated_OT_code' => chr(65 + $h) . str_pad((string) $slot, 2, '0', STR_PAD_LEFT),
                    'gender' => $slot % 2 ? 'Female' : 'Male', 'email' => "ot{$pk}@example.test", 'contact_no' => '98' . $pk,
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
