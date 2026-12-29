<?php

namespace Tests\Feature;

use App\Services\ClubSociety\DrawService as Draw;
use App\Services\ClubSociety\ElectionSetupService as Setup;
use App\Services\ClubSociety\NominationService as Nominations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Club/ Society Election, Phase 2: Stage 1, two-post choices, open seats (decision
 * D-1), the gender pre-check (decision D-2) and the Chief Steward draw.
 *
 * The draw order is fixed through DrawService::$shuffler so the Figma Kangchenjunga
 * example (screens 07 and 08) is reproduced exactly. In-memory SQLite built from the
 * module's own migrations; never touches an application database.
 */
class ElectionDrawTest extends TestCase
{
    use \Tests\Feature\Concerns\SeedsDefaultClubMapping;

    private const FC = 101;
    private const DN = 501;
    private const ADN = 502;
    private const IT_TA = 503;

    /** first name => [pk, last name, OT code, gender] — Kangchendjunga House */
    private const OTS = [
        'Rohan'     => [2001, 'Mehta', 'A19', 'Male'],
        'Kabir'     => [2002, 'Singh', 'B07', 'Male'],
        'Tanvi'     => [2003, 'Rao', 'C12', 'Female'],
        'Siddharth' => [2004, 'Jain', 'A27', 'Male'],
        'Riya'      => [2005, 'Das', 'D05', 'Female'],
        'Aditya'    => [2006, 'Kumar', 'B30', 'Male'],
        'Karan'     => [2007, 'Malhotra', 'C08', 'Male'],
        'Diya'      => [2008, 'Shah', 'A33', 'Female'],
        'Yash'      => [2009, 'Verma', 'D14', 'Male'],
        'Dev'       => [2010, 'Patel', 'B16', 'Male'],
        'Manav'     => [2011, 'Gill', 'C25', 'Male'],
        'Neha'      => [2012, 'Joshi', 'D21', 'Female'],
        'Varun'     => [2013, 'Ahuja', 'A08', 'Male'],
        'Ishita'    => [2014, 'Goel', 'B02', 'Female'],
        'Hemant'    => [2015, 'Rao', 'B11', 'Male'],
        'Tushar'    => [2016, 'Pillai', 'C03', 'Male'],
        'Pooja'     => [2017, 'Venkat', 'D09', 'Female'],
        'Shreya'    => [2018, 'Iyer', 'A02', 'Female'],
        'Rahul'     => [2019, 'Nair', 'B21', 'Male'],
        'Meher'     => [2020, 'Kaur', 'C17', 'Female'],
        'Ira'       => [2021, 'Sen', 'D30', 'Female'],
        'Sana'      => [2022, 'Khan', 'A40', 'Female'],
        'Arjun'     => [2023, 'Bose', 'B40', 'Male'],
    ];

    /** Figma 07: who is nominated for what, in the draw order of each post. */
    private array $orders = [
        'Steward' => ['Rohan', 'Kabir', 'Tanvi', 'Siddharth', 'Riya', 'Aditya', 'Karan', 'Diya', 'Yash', 'Dev', 'Manav', 'Neha', 'Varun', 'Ishita'],
        'Mess Representative' => ['Tanvi', 'Hemant', 'Tushar', 'Pooja'],
        'Society for Social Service Representative' => ['Shreya', 'Rahul', 'Karan'],
        'House Journal Society Representative' => ['Meher'],
        'Alumni Association Representative' => ['Ira'],
        'CHIEF' => ['Kabir', 'Rohan', 'Siddharth', 'Riya', 'Aditya', 'Karan', 'Diya', 'Yash', 'Neha', 'Ishita'],
    ];

    private ?string $previousConnection = null;
    private int $kj;
    /** @var array<string, int> */
    private array $posts = [];

    protected function setUp(): void
    {
        parent::setUp();

        // These tests act on simulated dates days apart within one session; a real session
        // would have idled out between them, which is not what they test.
        $this->withoutMiddleware(\App\Http\Middleware\EnforceIdleLimit::class);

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
            '2026_12_10_000031_create_election_meeting_schedule_table.php',
        ] as $file) {
            (include database_path('migrations/society/'.$file))->up();
        }

        $this->withoutMiddleware();
        view()->share('errors', new ViewErrorBag());
        $this->stubLayout();
        $this->seedCourse();

        Draw::$shuffler = function (array $pks, object $post, string $stage) {
            $names = $this->orders[$stage === Draw::CHIEF ? 'CHIEF' : $post->title] ?? [];
            $order = array_values(array_filter(array_map(fn ($n) => self::OTS[$n][0], $names), fn ($pk) => in_array($pk, $pks, true)));

            return array_merge($order, array_values(array_diff($pks, $order)));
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

    private function pk(string $name): int
    {
        return self::OTS[$name][0];
    }

    private function postPk(string $title): int
    {
        return $this->posts[$title];
    }

    private function atIst(string $ist): void
    {
        $this->travelTo(Carbon::parse($ist, 'Asia/Kolkata'));
    }

    /** Self-nominate everyone in $orders (except the Chief order) while the window is open, then close it. */
    private function nominateAll(): void
    {
        $this->atIst('2026-08-26 12:00');
        foreach ($this->orders as $title => $names) {
            if ($title === 'CHIEF') {
                continue;
            }
            foreach ($names as $name) {
                Nominations::nominateSelf($this->pk($name), self::FC, $this->postPk($title));
            }
        }
        $this->atIst('2026-08-28 10:00');
    }

    private function meta(): array
    {
        return ['venue' => 'Ambedkar Hall', 'run_at' => '2026-08-28T11:00', 'run_by' => self::IT_TA, 'witness' => self::DN];
    }

    private function runStage1(): object
    {
        return Draw::runStage1(self::FC, $this->kj, $this->meta(), 1);
    }

    /** @return array<string, array{0:string, 1:?string, 2:?string}> name => [outcome, remark, seat] */
    private function result(object $run, string $post): array
    {
        $names = collect(self::OTS)->mapWithKeys(fn ($o, $n) => [$o[0] => $n]);

        return DB::table('election_draw_rank')
            ->where('election_draw_run_pk', $run->pk)
            ->where('election_post_pk', $this->postPk($post))
            ->orderBy('rank_no')
            ->get()
            ->mapWithKeys(fn ($r) => [$names[(int) $r->student_pk] => [$r->outcome, $r->remark, $r->seat]])
            ->all();
    }

    private function holders(object $run, string $post): array
    {
        return collect($this->result($run, $post))->filter(fn ($r) => in_array($r[2], ['HELD', 'FILLED'], true))->keys()->all();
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

    // ---- Stage 1 ------------------------------------------------------------------

    public function test_stage1_reproduces_the_figma_kangchenjunga_result(): void
    {
        $this->nominateAll();
        $run = $this->runStage1();

        $this->assertSame('RND-FC101-KJ-01', $run->run_code);
        $this->assertSame(['Ambedkar Hall', '2026-08-28 11:00:00', self::IT_TA, self::DN],
            [$run->venue, $run->run_at, (int) $run->run_by_employee_pk, (int) $run->witness_employee_pk]);

        $steward = $this->result($run, 'Steward');
        $this->assertSame(array_slice($this->orders['Steward'], 0, 14), array_keys($steward), 'ranks follow the shuffled order');
        foreach (['Rohan', 'Kabir', 'Tanvi', 'Siddharth', 'Riya', 'Aditya', 'Karan', 'Diya', 'Yash'] as $name) {
            $this->assertSame(['SELECTED', null, 'HELD'], $steward[$name], $name);
        }
        $this->assertSame(['SKIPPED_GENDER', 'Skipped: a woman is needed to meet the ⅓ rule', null], $steward['Dev']);
        $this->assertSame(['SKIPPED_GENDER', 'Skipped: a woman is needed to meet the ⅓ rule', null], $steward['Manav']);
        $this->assertSame(['MOVED_UP', 'Moved up to meet the ⅓ rule (4th woman)', 'HELD'], $steward['Neha']);
        $this->assertSame(['BELOW_LIMIT', 'Below the seat limit', null], $steward['Varun']);
        $this->assertSame(['BELOW_LIMIT', 'Below the seat limit', null], $steward['Ishita']);

        $this->assertSame(['Tanvi', 'Hemant'], $this->holders($run, 'Mess Representative'));
        $this->assertSame(['Shreya', 'Rahul'], $this->holders($run, 'Society for Social Service Representative'));
        $this->assertSame('BELOW_LIMIT', $this->result($run, 'Society for Social Service Representative')['Karan'][0]);

        $board = Draw::houseBoard(self::FC, $this->kj);
        $stewardResult = $board->results->firstWhere('title', 'Steward');
        $this->assertSame([10, 4, 6], [$stewardResult->held, $stewardResult->women, $stewardResult->men]);
        $this->assertSame(1, $board->summary->twoPost, 'Tanvi is selected as Steward and Mess Representative');
        $this->assertSame([$this->pk('Tanvi')], $board->conflicts->map(fn ($c) => $c->student->pk)->all());
    }

    public function test_stage1_runs_once_after_the_close_and_checks_the_meeting_details_given(): void
    {
        $this->nominateAll();
        $this->atIst('2026-08-27 22:00');
        $this->refused(fn () => $this->runStage1(), 'after the nomination window closes');

        $this->atIst('2026-08-28 10:00');
        // Every meeting detail is optional; one that is given must be right.
        $this->refused(fn () => Draw::runStage1(self::FC, $this->kj, ['run_by' => 999999] + $this->meta(), 1), 'Choose who runs the draw');
        $this->refused(fn () => Draw::runStage1(self::FC, $this->kj, ['witness' => self::IT_TA] + $this->meta(), 1), 'DN or ADN of this House');

        $run = $this->runStage1();
        $this->refused(fn () => $this->runStage1(), 'already been run for Kangchendjunga (Run ID RND-FC101-KJ-01)');

        // Nominations of the House are locked once the order is drawn.
        $this->refused(fn () => Nominations::addStaffNomination(self::FC, $this->kj, $this->postPk('Steward'), $this->pk('Sana'), self::DN, 1), 'Stage 1 has been run');
        $this->assertSame(1, DB::table('election_draw_run')->count());
        $this->assertSame($run->pk, Draw::run(self::FC, $this->kj, Draw::STAGE1)->pk);
    }

    public function test_the_shuffle_is_a_permutation_of_the_nominees(): void
    {
        Draw::$shuffler = null;
        $post  = (object) ['title' => 'Steward'];
        $order = Draw::shuffle([5, 3, 9, 1, 7], $post, Draw::STAGE1);
        sort($order);
        $this->assertSame([1, 3, 5, 7, 9], $order);
    }

    // ---- D-2: gender pre-check --------------------------------------------------------

    public function test_D2_a_gender_short_of_nominees_is_a_warning_and_the_draw_still_runs(): void
    {
        $this->orders['Steward'] = array_values(array_diff($this->orders['Steward'], ['Neha', 'Ishita']));
        $this->nominateAll();

        $ready = Draw::readiness(self::FC, $this->kj);
        $this->assertSame([], $ready->blocking);
        $this->assertStringContainsString('Steward: the ⅓ rule asks for at least 4 women among the nominees; there are 3. Stage 1 can still run', implode(' ', $ready->warnings));

        // Run now: the 3 women all hold a seat, nobody is skipped for a woman who is not there.
        $run = $this->runStage1();
        $stewards = DB::table('election_draw_rank')->where('election_draw_run_pk', $run->pk)->where('election_post_pk', $this->postPk('Steward'))->get();
        $this->assertCount(10, $stewards->whereIn('seat', ['HELD']));
        $this->assertSame(3, $stewards->whereIn('seat', ['HELD'])->where('gender', 'F')->count());
        $this->assertSame(0, $stewards->where('outcome', 'SKIPPED_GENDER')->where('gender', 'M')->count());
    }

    public function test_D2_a_dn_adn_woman_tops_up_the_steward_nominees(): void
    {
        $this->orders['Steward'] = array_values(array_diff($this->orders['Steward'], ['Neha', 'Ishita']));
        $this->nominateAll();

        // 12 nominations for 10 seats: no seat shortfall, but a woman can still be added; a man cannot.
        $this->refused(fn () => Nominations::addStaffNomination(self::FC, $this->kj, $this->postPk('Steward'), $this->pk('Arjun'), self::DN, 1),
            'no shortfall and 9 men already meet the ⅓ rule');
        Nominations::addStaffNomination(self::FC, $this->kj, $this->postPk('Steward'), $this->pk('Sana'), self::DN, 1);

        $this->assertSame([], Draw::readiness(self::FC, $this->kj)->warnings);
        $this->runStage1();
    }

    public function test_D2_single_seat_stage2_posts_are_never_blocked_by_gender(): void
    {
        $this->orders['House Journal Society Representative'] = ['Arjun'];
        $this->nominateAll();

        $ready = Draw::readiness(self::FC, $this->kj);
        $this->assertSame([], $ready->blocking);
        $this->assertSame('⅓ rule checked across Houses in Stage 2', $ready->posts->firstWhere('title', 'House Journal Society Representative')->applied);
        $this->assertSame('No gender rule', $ready->posts->firstWhere('title', 'Mess Representative')->applied);
        $this->assertSame('At least 4 women and 4 men (⅓ rule)', $ready->posts->firstWhere('title', 'Steward')->applied);
    }

    public function test_a_seat_shortfall_is_a_warning_and_never_stops_stage1(): void
    {
        $this->orders['Alumni Association Representative'] = [];
        $this->nominateAll();

        $ready = Draw::readiness(self::FC, $this->kj);
        $this->assertSame([], $ready->blocking);
        $this->assertStringContainsString('Alumni Association Representative: short by 1. The draw can still run', implode(' ', $ready->warnings));

        DB::table('election_rule')->update(['shortfall_mode' => 'VACANT']);
        $this->assertSame(['Alumni Association Representative: 1 seat will stay vacant.'], Draw::readiness(self::FC, $this->kj)->warnings);
        $this->runStage1();
    }

    // ---- two-post choices -------------------------------------------------------------

    public function test_figma_08_tanvi_keeps_mess_and_her_steward_seat_goes_to_ishita(): void
    {
        $this->nominateAll();
        $run = $this->runStage1();

        $option = Draw::houseBoard(self::FC, $this->kj)->conflicts->first()->options->firstWhere('title', 'Mess Representative');
        $this->assertSame(['The Steward seat goes to Ishita Goel (B02), the next eligible woman (⅓ rule).'], $option->effects);

        $this->refused(fn () => Draw::confirmChoice($run->pk, $this->pk('Tanvi'), $this->postPk('Mess Representative'), self::IT_TA, null, 1), 'DN or ADN');

        Draw::confirmChoice($run->pk, $this->pk('Tanvi'), $this->postPk('Mess Representative'), self::ADN, 'Prefers the Mess', 1);

        $steward = $this->result($run, 'Steward');
        $this->assertSame(['SELECTED', null, 'RELEASED'], $steward['Tanvi'], 'the draw result never changes; only the seat does');
        $this->assertSame('FILLED', $steward['Ishita'][2]);
        $this->assertSame(['Rohan', 'Kabir', 'Siddharth', 'Riya', 'Aditya', 'Karan', 'Diya', 'Yash', 'Neha', 'Ishita'], $this->holders($run, 'Steward'));
        $this->assertSame(['Tanvi', 'Hemant'], $this->holders($run, 'Mess Representative'));
        $this->assertSame('Next eligible woman (⅓ rule): takes the seat Tanvi Rao released',
            DB::table('election_draw_rank')->where('student_pk', $this->pk('Ishita'))->value('seat_remark'));

        $choice = DB::table('election_two_post_choice')->first();
        $this->assertSame(['OT_CHOOSES', $this->pk('Ishita'), 'NEXT_IN_ORDER', self::ADN, 'Prefers the Mess'],
            [$choice->mode, (int) $choice->replacement_student_pk, $choice->replacement_via, (int) $choice->confirmed_by_employee_pk, $choice->remarks]);

        // Final: the choice cannot be made again or changed, and the Run ID is unchanged.
        $this->refused(fn () => Draw::confirmChoice($run->pk, $this->pk('Tanvi'), $this->postPk('Steward'), self::DN, null, 1), 'holds only one post');
        $this->assertSame(['RND-FC101-KJ-01'], DB::table('election_draw_run')->pluck('run_code')->all());
        $this->assertTrue(Draw::houseBoard(self::FC, $this->kj)->conflicts->isEmpty());
    }

    public function test_keeping_steward_gives_the_mess_seat_to_the_next_in_order(): void
    {
        $this->nominateAll();
        $run = $this->runStage1();

        Draw::confirmChoice($run->pk, $this->pk('Tanvi'), $this->postPk('Steward'), self::DN, null, 1);

        $this->assertSame(['Hemant', 'Tushar'], $this->holders($run, 'Mess Representative'));
        $this->assertSame('Next in order: takes the seat Tanvi Rao released',
            DB::table('election_draw_rank')->where('student_pk', $this->pk('Tushar'))->value('seat_remark'));
    }

    public function test_higher_rank_mode_keeps_the_better_ranked_post_automatically(): void
    {
        DB::table('election_rule')->update(['two_post_mode' => 'HIGHER_RANK']);
        $this->nominateAll();
        $run = $this->runStage1();

        // Tanvi ranked 1st for Mess and 3rd for Steward.
        $this->assertSame('RELEASED', $this->result($run, 'Steward')['Tanvi'][2]);
        $this->assertContains('Ishita', $this->holders($run, 'Steward'));
        $this->assertSame('HIGHER_RANK', DB::table('election_two_post_choice')->value('mode'));
        $this->refused(fn () => Draw::confirmChoice($run->pk, $this->pk('Tanvi'), $this->postPk('Steward'), self::DN, null, 1), 'ranked higher');
    }

    // ---- D-1: open seat after a two-post choice ---------------------------------------

    public function test_D1_no_woman_left_so_the_dn_adn_adds_one_who_takes_the_seat(): void
    {
        $this->orders['Steward'] = array_values(array_diff($this->orders['Steward'], ['Ishita']));
        $this->nominateAll();
        $run = $this->runStage1();

        Draw::confirmChoice($run->pk, $this->pk('Tanvi'), $this->postPk('Mess Representative'), self::DN, null, 1);

        $open = Draw::openSeats($run->pk);
        $this->assertCount(1, $open);
        $this->assertSame([null, 'GENDER'], [$open->first()->replacement_via, $open->first()->open_reason]);
        $seat = Draw::houseBoard(self::FC, $this->kj)->open->first();
        $this->assertSame(['F', false], [$seat->gender, $seat->relaxed]);
        $offered = $seat->candidates->pluck('pk')->all();
        $this->assertContains($this->pk('Sana'), $offered, 'a free woman of the House is offered');
        $this->assertNotContains($this->pk('Arjun'), $offered, 'a man is not offered while a woman is free');
        $this->assertNotContains($this->pk('Ira'), $offered, 'an OT holding a seat is not offered');
        $this->assertNotContains($this->pk('Tanvi'), $offered, 'the OT who gave the seat up is not offered');
        $this->refused(fn () => Draw::runChief(self::FC, $this->kj, $this->meta(), 1), 'Fill the open seats first');

        $choicePk = (int) $open->first()->pk;
        $this->refused(fn () => Draw::fillOpenSeat($choicePk, $this->pk('Arjun'), self::DN, 1), 'A woman is needed to meet the ⅓ rule for Steward');
        $this->refused(fn () => Draw::fillOpenSeat($choicePk, $this->pk('Ira'), self::DN, 1), 'already holds a seat');
        $this->refused(fn () => Draw::fillOpenSeat($choicePk, $this->pk('Tanvi'), self::DN, 1), 'gave up the seat');
        $this->refused(fn () => Draw::fillOpenSeat($choicePk, $this->pk('Sana'), self::IT_TA, 1), 'DN or ADN');

        Draw::fillOpenSeat($choicePk, $this->pk('Sana'), self::ADN, 1);

        $this->assertSame(['ADDED', 'Gender shortfall after two-post choice', 'FILLED'], $this->result($run, 'Steward')['Sana']);
        $this->assertSame(14, (int) DB::table('election_draw_rank')->where('student_pk', $this->pk('Sana'))->value('rank_no'));
        $this->assertSame(['DN_ADN', self::ADN], [
            DB::table('election_nomination')->where('nominee_student_pk', $this->pk('Sana'))->value('source'),
            (int) DB::table('election_nomination')->where('nominee_student_pk', $this->pk('Sana'))->value('nominated_by_employee_pk'),
        ]);
        $this->assertSame(['RND-FC101-KJ-01'], DB::table('election_draw_run')->pluck('run_code')->all(), 'the Run ID is unchanged');
        $this->assertTrue(Draw::openSeats($run->pk)->isEmpty());
        $this->refused(fn () => Draw::fillOpenSeat($choicePk, $this->pk('Pooja'), self::DN, 1), 'no longer open');
    }

    public function test_D1_with_no_woman_of_the_house_able_to_take_it_the_seat_follows_the_draw_order(): void
    {
        $this->orders['Steward'] = array_values(array_diff($this->orders['Steward'], ['Ishita']));
        $this->nominateAll();
        $run = $this->runStage1();
        Draw::confirmChoice($run->pk, $this->pk('Tanvi'), $this->postPk('Mess Representative'), self::DN, null, 1);

        // A seat left open for a woman: every woman of the House who could take it leaves.
        $seat = Draw::houseBoard(self::FC, $this->kj)->open->first();
        $this->assertNull($seat->next, 'a free woman of the House is still there for the DN/ADN to add');
        DB::table('student_course_group_map')->whereIn('student_master_pk', $seat->candidates->pluck('pk')->all())->update(['active_inactive' => 0]);

        // Now nobody can meet the rule, so the next nominee of the Steward order takes it.
        $seat = Draw::houseBoard(self::FC, $this->kj)->open->first();
        $this->assertNotNull($seat->next);
        $nextPk = (int) $seat->next->pk;
        $this->assertSame('M', Draw::genderOf($nextPk));

        $admin = (new \App\Models\User())->forceFill(['pk' => 1, 'user_id' => 1, 'user_category' => 'E']);
        $this->actingAs($admin)->withSession(['user_roles' => ['Super Admin']]);
        $this->get(route('master.election.draw.index', ['course' => self::FC, 'house' => $this->kj]))
            ->assertOk()
            ->assertSee('Give the seat to ' . $seat->next->name)
            ->assertSee(route('master.election.draw.open_seat.pass', ['choice' => $seat->pk]), false);

        $choice = Draw::passOpenSeat((int) $seat->pk, 1);
        $this->assertSame(['NEXT_IN_ORDER', $nextPk, null], [$choice->replacement_via, (int) $choice->replacement_student_pk, $choice->open_reason]);
        $this->assertSame('FILLED', DB::table('election_draw_rank')->where('election_draw_run_pk', $run->pk)->where('student_pk', $nextPk)->where('election_post_pk', $this->postPk('Steward'))->value('seat'));
        $this->assertTrue(Draw::openSeats($run->pk)->isEmpty());
        $this->refused(fn () => Draw::passOpenSeat((int) $seat->pk, 1), 'no longer open');
    }

    public function test_D1_the_dn_adn_may_pick_a_free_nominee_of_the_order_instead_of_the_next_one(): void
    {
        $this->orders['Steward'] = array_values(array_diff($this->orders['Steward'], ['Ishita']));
        $this->nominateAll();
        $run = $this->runStage1();
        Draw::confirmChoice($run->pk, $this->pk('Tanvi'), $this->postPk('Mess Representative'), self::DN, null, 1);
        $seat = Draw::houseBoard(self::FC, $this->kj)->open->first();
        DB::table('student_course_group_map')->whereIn('student_master_pk', $seat->candidates->pluck('pk')->all())->update(['active_inactive' => 0]);

        $seat = Draw::houseBoard(self::FC, $this->kj)->open->first();
        $steward = $this->postPk('Steward');
        $freeInOrder = DB::table('election_draw_rank')->where('election_draw_run_pk', $run->pk)->where('election_post_pk', $steward)->whereNull('seat')
            ->pluck('student_pk')->map(fn ($p) => (int) $p)->all();
        $offered = $seat->candidates->pluck('pk')->all();
        $this->assertNotEmpty($freeInOrder);
        foreach ($freeInOrder as $pk) {
            if (DB::table('election_draw_rank')->where('election_draw_run_pk', $run->pk)->where('student_pk', $pk)->whereIn('seat', ['HELD', 'FILLED'])->doesntExist()) {
                $this->assertContains($pk, $offered, 'a free nominee of the Steward order is offered in the dropdown');
            }
        }

        // The DN/ADN picks the last free nominee rather than the next one.
        $pick = (int) collect($offered)->filter(fn ($p) => in_array($p, $freeInOrder, true))->last();
        $this->assertNotSame((int) $seat->next->pk, $pick);
        $choice = Draw::fillOpenSeat((int) $seat->pk, $pick, self::ADN, 1);

        $this->assertSame(['DN_ADN', $pick, self::ADN], [$choice->replacement_via, (int) $choice->replacement_student_pk, (int) $choice->filled_by_employee_pk]);
        $rows = DB::table('election_draw_rank')->where('election_draw_run_pk', $run->pk)->where('election_post_pk', $steward)->where('student_pk', $pick)->get();
        $this->assertCount(1, $rows, 'the nominee takes their own row; no second nomination');
        $this->assertSame('FILLED', $rows[0]->seat);
        $this->assertTrue(Draw::openSeats($run->pk)->isEmpty());
    }

    public function test_D1_a_release_with_no_woman_left_anywhere_passes_straight_down_the_order(): void
    {
        $this->orders['Steward'] = array_values(array_diff($this->orders['Steward'], ['Ishita']));
        $this->nominateAll();
        $run = $this->runStage1();

        // As in a House with few women: no woman outside the Steward order is free to be added.
        $ranks = DB::table('election_draw_rank')->where('election_draw_run_pk', $run->pk)->get();
        $keep = $ranks->where('election_post_pk', $this->postPk('Steward'))->pluck('student_pk')
            ->merge($ranks->whereIn('seat', ['HELD', 'FILLED'])->pluck('student_pk'))->map(fn ($p) => (int) $p)->unique()->all();
        $women = DB::table('student_master')->where('gender', 'Female')->whereNotIn('pk', $keep)->pluck('pk')->all();
        DB::table('student_course_group_map')->whereIn('student_master_pk', $women)->update(['active_inactive' => 0]);

        Draw::confirmChoice($run->pk, $this->pk('Tanvi'), $this->postPk('Mess Representative'), self::DN, null, 1);

        $this->assertTrue(Draw::openSeats($run->pk)->isEmpty(), 'the seat is not left open for a woman nobody can supply');
        $this->assertSame('NEXT_IN_ORDER', DB::table('election_two_post_choice')->value('replacement_via'));
    }
    public function test_D1_in_vacant_mode_the_seat_stays_vacant(): void
    {
        DB::table('election_rule')->update(['shortfall_mode' => 'VACANT']);
        $this->orders['Steward'] = array_values(array_diff($this->orders['Steward'], ['Ishita']));
        $this->nominateAll();
        $run = $this->runStage1();

        Draw::confirmChoice($run->pk, $this->pk('Tanvi'), $this->postPk('Mess Representative'), self::DN, null, 1);

        $this->assertSame('VACANT', DB::table('election_two_post_choice')->value('replacement_via'));
        $this->assertTrue(Draw::openSeats($run->pk)->isEmpty());
        $this->assertCount(9, $this->holders($run, 'Steward'));
    }

    // ---- Chief Steward ------------------------------------------------------------------

    public function test_figma_09_the_chief_steward_is_drawn_from_the_final_stewards(): void
    {
        $this->nominateAll();
        $run = $this->runStage1();
        $this->refused(fn () => Draw::runChief(self::FC, $this->kj, $this->meta(), 1), 'Confirm every two-post choice first');

        Draw::confirmChoice($run->pk, $this->pk('Tanvi'), $this->postPk('Mess Representative'), self::DN, null, 1);
        $chief = Draw::runChief(self::FC, $this->kj, $this->meta(), 1);

        $this->assertSame('RND-FC101-KJ-02', $chief->run_code);
        $order = DB::table('election_draw_rank')->where('election_draw_run_pk', $chief->pk)->orderBy('rank_no')->get();
        $this->assertCount(10, $order);
        $this->assertSame([$this->pk('Kabir'), 'CHIEF', 'Chief Steward'], [(int) $order[0]->student_pk, $order[0]->outcome, $order[0]->remark]);
        $this->assertSame(['STEWARD'], $order->slice(1)->pluck('outcome')->unique()->values()->all());
        $this->assertNotContains($this->pk('Tanvi'), $order->pluck('student_pk')->map(fn ($p) => (int) $p)->all());

        $this->refused(fn () => Draw::runChief(self::FC, $this->kj, $this->meta(), 1), 'already been drawn (Run ID RND-FC101-KJ-02)');
        $this->refused(fn () => Draw::confirmChoice($run->pk, $this->pk('Karan'), $this->postPk('Steward'), self::DN, null, 1), 'Chief Steward has been drawn');

        $kj = Draw::overview(self::FC)->houses->firstWhere('pk', $this->kj);
        $this->assertSame(['Done', 'Kabir Singh'], [$kj->status, $kj->chief->name]);
    }

    // ---- Reports: Nomination Summary (BRD Addendum v1.1 Feature H) ----------------------

    public function test_the_nomination_summary_counts_each_house_and_post_and_shows_each_result(): void
    {
        $this->nominateAll();
        $result = fn () => \App\Services\ClubSociety\NominationReport::list(self::FC, $this->kj, $this->postPk('Steward'))
            ->items->mapWithKeys(fn ($r) => [explode(' ', $r->name)[0] => [$r->result, $r->note]]);

        $summary = \App\Services\ClubSociety\NominationReport::summary(self::FC);
        $cell = $summary->cells[$this->kj];
        $this->assertSame([14, 4, 3, 1, 1], [
            $cell->posts[$this->postPk('Steward')], $cell->posts[$this->postPk('Mess Representative')],
            $cell->posts[$this->postPk('Society for Social Service Representative')],
            $cell->posts[$this->postPk('House Journal Society Representative')], $cell->posts[$this->postPk('Alumni Association Representative')],
        ]);
        $this->assertSame([23, 21], [$cell->total, $cell->ots], 'Tanvi and Karan nominated for two posts each');
        $this->assertSame([23, 21, 2, 0, 0], [$summary->cards->total, $summary->cards->ots, $summary->cards->twoPosts, $summary->cards->dnAdn, $summary->cards->peer]);
        $this->assertSame(['Draw not run', null], $result()['Rohan']);

        $run = $this->runStage1();
        Draw::confirmChoice($run->pk, $this->pk('Tanvi'), $this->postPk('Mess Representative'), self::DN, null, 1);
        Draw::runChief(self::FC, $this->kj, $this->meta(), 1);

        $rows = $result();
        $this->assertCount(14, $rows);
        $this->assertSame(['Selected', 'Chief Steward'], $rows['Kabir']);
        $this->assertSame(['Released', 'Selected, then kept Mess Representative'], $rows['Tanvi']);
        $this->assertSame(['Selected', 'Next eligible woman (⅓ rule): takes the seat Tanvi Rao released'], $rows['Ishita']);
        $this->assertSame('Not selected', $rows['Manav'][0]);

        $list = \App\Services\ClubSociety\NominationReport::list(self::FC, $this->kj, $this->postPk('Steward'));
        $this->assertSame([10, 14, 14, 5, 9, 14, 0, 0], [$list->cards->seats, $list->cards->nominations, $list->cards->ots,
            $list->cards->women, $list->cards->men, $list->cards->self, $list->cards->peer, $list->cards->dnAdn]);
        $this->assertSame('Mess Representative', $list->items->firstWhere('name', 'Tanvi Rao')->also);

        $this->get(route('master.club.society.reports.index', ['course' => self::FC]))
            ->assertOk()->assertSee('Nomination Summary')->assertSee('Kangchendjunga House')
            ->assertSee(route('master.club.society.reports.nominations', ['course' => self::FC, 'house' => $this->kj, 'post' => $this->postPk('Steward')]));
        $this->get(route('master.club.society.reports.nominations', ['course' => self::FC, 'house' => $this->kj, 'post' => $this->postPk('Steward')]))
            ->assertOk()->assertSee('Kangchendjunga House · Steward')->assertSee('RND-FC101-KJ-01')->assertSee('Selected, then kept Mess Representative');
        $this->get(route('master.club.society.reports.nominations', ['course' => self::FC, 'house' => 99999]))->assertNotFound();
    }

    // ---- codes -----------------------------------------------------------------------

    public function test_run_codes_follow_course_and_house(): void
    {
        $this->assertSame('FC101', Draw::courseCode(self::FC));
        DB::table('course_master')->where('pk', self::FC)->update(['couse_short_name' => null]);
        $this->assertSame('FC101', Draw::courseCode(self::FC), 'read from "101st Foundation Course"');

        $this->assertSame(['KJ', 'KJ', 'ND', 'SK', 'NB', 'RO', 'AB'], array_map([Draw::class, 'houseCode'],
            ['Kangchendjunga', 'Kangchenjunga House', 'Nanda Devi', 'Stok Kangri', 'Namcha Barwa', 'Rohtang', 'Annapurna Base']));
    }

    // ---- screens ----------------------------------------------------------------------

    public function test_the_screens_show_overview_readiness_result_and_choices(): void
    {
        $this->nominateAll();

        $this->get(route('master.election.draw.index', ['course' => self::FC]))
            ->assertOk()
            ->assertSee('Drive overview')
            ->assertSee('Ready for Stage 1')
            ->assertSee(route('master.election.draw.index', ['course' => self::FC, 'house' => $this->kj]));

        // "Open" shows the House on its own page, without the overview tables.
        $this->get(route('master.election.draw.index', ['course' => self::FC, 'house' => $this->kj]))
            ->assertOk()
            ->assertSee('Back to Drive overview')
            ->assertDontSee('Stage 2 – positions in clubs and societies')
            ->assertSee('At least 4 women and 4 men (⅓ rule)');

        $this->get(route('master.house.nominations.index', ['course' => self::FC, 'house' => $this->kj]))
            ->assertOk()
            ->assertSee('Also nominated for')
            ->assertSee('Women 5 · Men 9 · needs 4 each')
            ->assertSee('Mess Representative');

        $this->post(route('master.election.draw.stage1', ['course' => self::FC, 'house' => $this->kj]), $this->meta())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('master.election.draw.index', ['course' => self::FC, 'house' => $this->kj]));

        $this->get(route('master.election.draw.index', ['course' => self::FC]))
            ->assertOk()
            ->assertSee('Two-post choices pending (1)');
        $this->get(route('master.election.draw.index', ['course' => self::FC, 'house' => $this->kj]))
            ->assertOk()
            ->assertSee('RND-FC101-KJ-01')
            ->assertSee('Moved up to meet the ⅓ rule (4th woman)')
            ->assertSee('Also selected as Mess Representative')
            ->assertSee('Resolve two-post selections')
            ->assertSee('The Steward seat goes to Ishita Goel (B02), the next eligible woman (⅓ rule).');

        $runPk = (int) DB::table('election_draw_run')->value('pk');
        $this->post(route('master.election.draw.two_post', ['run' => $runPk]), [
            'student' => $this->pk('Tanvi'), 'keep' => $this->postPk('Mess Representative'), 'employee' => self::DN,
        ])->assertSessionHasNoErrors();

        $this->get(route('master.election.draw.index', ['course' => self::FC]))
            ->assertOk()
            ->assertSee('Ready for Chief Steward draw');
        $this->get(route('master.election.draw.index', ['course' => self::FC, 'house' => $this->kj]))
            ->assertOk()
            ->assertSee('Next eligible woman (⅓ rule): takes the seat Tanvi Rao released');
    }

    public function test_the_drives_list_and_the_draw_results_download(): void
    {
        $this->nominateAll();
        $this->runStage1();
        $read = fn ($response) => \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();
        $url  = fn ($format, $query) => route('master.election.draw.result.export', ['course' => self::FC, 'format' => $format] + $query);

        $this->get(route('master.election.draw.index', ['course' => self::FC, 'house' => $this->kj]))
            ->assertOk()
            ->assertSee($url('excel', ['house' => $this->kj]), false)
            ->assertSee($url('pdf', ['house' => 'all']), false)
            ->assertSee($url('excel', ['stage' => 2]), false);

        // Stage 1 of the House, as on screen: rank order, result and remarks.
        $rows   = $read($this->get($url('excel', ['house' => $this->kj]))->assertOk());
        $header = array_search('House', array_column($rows, 0), true);
        $this->assertNotFalse($header);
        $this->assertSame(['House', 'Run ID', 'Post', 'Rank', 'Nominee', 'OT Code', 'Gender', 'Result', 'Remarks'], array_slice($rows[$header], 0, 9));
        $neha = collect($rows)->first(fn ($r) => $r[2] === 'Steward' && str_starts_with((string) $r[4], 'Neha'));
        $this->assertSame(['RND-FC101-KJ-01', 'Selected', 'Moved up to meet the ⅓ rule (4th woman)'], [$neha[1], $neha[7], $neha[8]]);

        $this->assertStringContainsString('RND-FC101-KJ-01', $this->get($url('csv', ['house' => 'all']))->assertOk()->streamedContent());
        $this->get($url('print', ['stage' => 2]))->assertOk()->assertSee('Stage 2 result');
        $this->get($url('excel', ['house' => 999999]))->assertNotFound();
        $this->get($url('word', ['house' => $this->kj]))->assertNotFound();

        $this->get(route('master.election.draw.index'))->assertOk()
            ->assertSee(route('master.election.draw.drives.export', ['format' => 'excel', 'status' => 'active']), false);
        $this->assertStringContainsString('Office Bearers', $this->get(route('master.election.draw.drives.export', ['format' => 'csv']))->assertOk()->streamedContent());
    }

    public function test_the_super_admin_sees_each_form_in_turn(): void
    {
        $admin = (new \App\Models\User())->forceFill(['pk' => 1, 'user_id' => 1, 'user_category' => 'E']);
        $this->actingAs($admin)->withSession(['user_roles' => ['Super Admin']]);
        $url = route('master.election.draw.index', ['course' => self::FC, 'house' => $this->kj]);

        $this->orders['Steward'] = array_values(array_diff($this->orders['Steward'], ['Ishita']));
        $this->nominateAll();
        $this->get($url)->assertOk()
            ->assertSee('Run Stage 1')
            ->assertSee('Once run, the shuffled order is locked and saved with a Run ID.')
            ->assertSee('Radhika Menon (Director&#039;s Nominee)', false);

        $run = $this->runStage1();
        $this->get($url)->assertOk()->assertSee('Choice confirmed by')->assertSee('Keep Mess Representative')
            ->assertSee('The Steward seat stays open: no eligible nominee is left to meet the ⅓ rule. The DN/ADN adds a nomination for it.');

        Draw::confirmChoice($run->pk, $this->pk('Tanvi'), $this->postPk('Mess Representative'), self::DN, null, 1);
        $this->get($url)->assertOk()
            ->assertSee('Open seats')
            ->assertSee('Gender shortfall after two-post choice')
            ->assertSee('Choose a woman to meet the ⅓ rule.')
            ->assertSee('Sana Khan')
            ->assertDontSee('<option value="' . $this->pk('Arjun') . '">', false);

        Draw::fillOpenSeat((int) Draw::openSeats($run->pk)->first()->pk, $this->pk('Sana'), self::DN, 1);
        $this->get($url)->assertOk()->assertSee('Run Chief Steward Draw')->assertSee('Mohan Lal');

        Draw::runChief(self::FC, $this->kj, $this->meta(), 1);
        $this->get($url)->assertOk()->assertSee('RND-FC101-KJ-02')
            ->assertSee('Run Chief Steward Draw again')
            ->assertSee('Run Stage 1 again')
            ->assertSee('name="rerun" value="1"', false);
    }

    // ---- optional fields and re-runs --------------------------------------------------

    public function test_the_draws_and_the_two_post_choice_need_no_details(): void
    {
        $this->nominateAll();
        $run = $this->runStage1();

        // "Choice confirmed by" may be left blank.
        $this->post(route('master.election.draw.two_post', ['run' => $run->pk]), [
            'student' => $this->pk('Tanvi'), 'keep' => $this->postPk('Mess Representative'),
        ])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('election_two_post_choice')->value('confirmed_by_employee_pk'));

        // Every field of the Chief Steward draw may be left blank; the date and time is now.
        $this->atIst('2026-08-29 15:30');
        $this->post(route('master.election.draw.chief', ['course' => self::FC, 'house' => $this->kj]), [])
            ->assertSessionHasNoErrors();
        $chief = Draw::run(self::FC, $this->kj, Draw::CHIEF);
        $this->assertSame([null, null, null, '2026-08-29 15:30:00'],
            [$chief->venue, $chief->run_by_employee_pk, $chief->witness_employee_pk, Carbon::parse($chief->run_at)->format('Y-m-d H:i:s')]);

        // So does Stage 1 (here run again with no details at all).
        $again = Draw::runStage1(self::FC, $this->kj, [], 1, true);
        $this->assertSame([null, null, null], [$again->venue, $again->run_by_employee_pk, $again->witness_employee_pk]);
    }

    public function test_stage1_and_the_chief_steward_can_be_run_again(): void
    {
        $this->orders['Steward'] = array_values(array_diff($this->orders['Steward'], ['Ishita']));
        $this->nominateAll();
        $first = $this->runStage1();
        Draw::confirmChoice($first->pk, $this->pk('Tanvi'), $this->postPk('Mess Representative'), self::DN, null, 1);
        Draw::fillOpenSeat((int) Draw::openSeats($first->pk)->first()->pk, $this->pk('Sana'), self::DN, 1);
        $chief = Draw::runChief(self::FC, $this->kj, $this->meta(), 1);
        $this->assertSame('RND-FC101-KJ-02', $chief->run_code);

        $this->refused(fn () => $this->runStage1(), 'already been run');

        // The Chief Steward again: a new Run ID, the earlier run kept as XCHIEF.
        $again = Draw::runChief(self::FC, $this->kj, $this->meta(), 1, true);
        $this->assertSame('RND-FC101-KJ-03', $again->run_code);
        $this->assertSame('XCHIEF', DB::table('election_draw_run')->where('pk', $chief->pk)->value('stage'));

        // Stage 1 again: the old run, its Chief Steward draw and the DN/ADN seat nomination are set aside.
        $this->post(route('master.election.draw.stage1', ['course' => self::FC, 'house' => $this->kj]), $this->meta() + ['rerun' => 1])
            ->assertSessionHasNoErrors();
        $second = Draw::run(self::FC, $this->kj, Draw::STAGE1);
        $this->assertSame('RND-FC101-KJ-04', $second->run_code);
        $this->assertNull(Draw::run(self::FC, $this->kj, Draw::CHIEF));
        $this->assertSame(['XSTAGE1', 'XCHIEF'], DB::table('election_draw_run')->whereIn('pk', [$first->pk, $again->pk])->orderBy('pk')->pluck('stage')->all());
        $this->assertSame('WITHDRAWN', DB::table('election_nomination')->where('nominee_student_pk', $this->pk('Sana'))->where('source', 'DN_ADN')->value('status'));
        $this->assertCount(1, Draw::conflicts($second->pk), 'the two-post choice is made again');
        $kj = Draw::overview(self::FC)->houses->firstWhere('pk', $this->kj);
        $this->assertSame(['Two-post choices pending (1)', 'RND-FC101-KJ-04'], [$kj->status, $kj->stage1->run_code]);
    }

    public function test_a_draw_is_not_run_again_after_stage2_or_the_published_order(): void
    {
        $this->nominateAll();
        $this->runStage1();
        DB::table('election_draw_run')->insert([
            'course_master_pk' => self::FC, 'election_body_pk' => 1, 'stage' => Draw::STAGE2, 'scope_key' => 'B1:STAGE2',
            'run_code' => 'RND-FC101-X-01', 'venue' => 'Hall', 'run_at' => '2026-08-29 10:00:00', 'run_by_employee_pk' => self::IT_TA,
            'locked_at' => '2026-08-29 10:00:00',
        ]);
        $this->refused(fn () => Draw::runStage1(self::FC, $this->kj, $this->meta(), 1, true), 'Stage 2 has been run');

        DB::table('election_draw_run')->where('stage', Draw::STAGE2)->delete();
        DB::table('appointment_order')->insert([
            'course_master_pk' => self::FC, 'type' => 'ORIGINAL', 'status' => 'PUBLISHED', 'order_no' => '1',
            'order_date' => '2026-09-01', 'signed_by_employee_pk' => self::DN, 'signer_designation' => 'Director', 'intro' => '-',
        ]);
        $this->refused(fn () => Draw::runStage1(self::FC, $this->kj, $this->meta(), 1, true), 'appointment order of this course is published');
    }

    public function test_the_house_meeting_schedule_is_drafted_published_and_cancelled_and_each_house_is_told(): void
    {
        $admin = (new \App\Models\User())->forceFill(['pk' => 1, 'user_id' => 1, 'user_category' => 'E']);
        $this->actingAs($admin)->withSession(['user_roles' => ['Super Admin']]);
        $this->nominateAll(); // now 28/08/2026 10:00, nominations closed 27/08 22:30
        $nd   = (int) DB::table('group_type_master_course_master_map')->where('group_name', 'Nanda Devi')->value('pk');
        $save = fn (array $rows) => $this->post(route('master.election.draw.schedule.save', ['course' => self::FC]), ['schedule' => $rows]);
        $bells = fn (string $title) => DB::table('notifications')->where('title', $title)->orderBy('receiver_user_id')->get();

        // The meeting is after nominations close; a House filled in part is refused.
        $save([$this->kj => ['venue' => 'Ambedkar Hall', 'date' => '2026-08-27', 'start' => '18:30', 'end' => '19:30']])
            ->assertSessionHasErrors(["schedule.{$this->kj}.date" => 'Kangchendjunga: the meeting must be after nominations close (27/08/2026, 10:30 PM).']);
        $save([$nd => ['venue' => 'Tagore Hall']])->assertSessionHasErrors(["schedule.{$nd}.date", "schedule.{$nd}.start", "schedule.{$nd}.end"]);
        $save([$this->kj => ['venue' => 'Ambedkar Hall', 'date' => '2026-08-28', 'start' => '19:30', 'end' => '18:30']])
            ->assertSessionHasErrors(["schedule.{$this->kj}.end" => 'Kangchendjunga: the end time must be after the start time.']);
        $this->flushSession();
        $this->withSession(['user_roles' => ['Super Admin']]);
        $this->assertSame(0, DB::table('election_meeting_schedule')->count());

        $save([$this->kj => ['venue' => 'Ambedkar Hall', 'date' => '2026-08-28', 'start' => '18:30', 'end' => '19:30'], $nd => ['venue' => '', 'date' => '', 'start' => '', 'end' => '']])
            ->assertSessionHasNoErrors()->assertRedirect(route('master.election.draw.index', ['course' => self::FC]) . '#ndSchedule');
        $this->assertSame(['DRAFT', 'Ambedkar Hall'], [DB::table('election_meeting_schedule')->value('status'), DB::table('election_meeting_schedule')->value('venue')]);
        $this->assertSame(0, DB::table('notifications')->count(), 'a draft tells nobody');

        $this->get(route('master.election.draw.index', ['course' => self::FC]))->assertOk()
            ->assertSee('Stage 1 – House meetings')->assertSee('Publish Randomisation Schedule')
            ->assertSee('This sends the schedule for Office Bearers – 101st FC to all OTs of the house and its DN/ADN through Sargam.')
            ->assertSee('06:30 PM – 07:30 PM')->assertSee('No meeting is set yet for Nanda Devi, Namcha Barwa and Stok Kangri.')
            ->assertSee('After publishing, the schedule can only be changed by cancelling and republishing.');

        // Publish: every OT of the House and its DN and ADN get a bell.
        $this->post(route('master.election.draw.schedule.publish', ['course' => self::FC]))->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Schedule published for Kangchendjunga. The OTs of the House and the DN/ADN have been notified.');
        $sent = $bells('House meeting scheduled');
        $this->assertCount(count(self::OTS) + 2, $sent);
        $this->assertSame([self::DN, self::ADN], $sent->where('module_name', 'ElectionScheduleStaff')->pluck('receiver_user_id')->map(fn ($p) => (int) $p)->values()->all());
        $this->assertSame('Kangchendjunga House meeting to select office bearers, 101st FC: 28/08/2026, 06:30 PM – 07:30 PM at Ambedkar Hall. The randomisation is run at the meeting.', $sent->first()->message);
        $this->assertSame(self::FC, (int) $sent->first()->reference_pk);

        // Published is locked: a save leaves it as it is, and there is nothing left to publish.
        $save([$this->kj => ['venue' => 'Tagore Hall', 'date' => '2026-08-29', 'start' => '10:00', 'end' => '11:00']])->assertSessionHasNoErrors();
        $this->assertSame(['PUBLISHED', 'Ambedkar Hall'], [DB::table('election_meeting_schedule')->value('status'), DB::table('election_meeting_schedule')->value('venue')]);
        $this->post(route('master.election.draw.schedule.publish', ['course' => self::FC]))->assertSessionHasErrors('schedule');
        $this->flushSession();
        $this->withSession(['user_roles' => ['Super Admin']]);

        // Run Stage 1 starts from the published meeting.
        $this->get(route('master.election.draw.index', ['course' => self::FC, 'house' => $this->kj]))->assertOk()
            ->assertSee('value="2026-08-28T18:30"', false)->assertSee('Cancel Schedule');

        // Cancel: back to draft, everyone told; then change and publish again.
        $this->post(route('master.election.draw.schedule.cancel', ['course' => self::FC, 'house' => $this->kj]))->assertSessionHasNoErrors();
        $this->assertSame('DRAFT', DB::table('election_meeting_schedule')->value('status'));
        $this->assertCount(count(self::OTS) + 2, $bells('House meeting cancelled'));
        $this->assertStringContainsString('on 28/08/2026, 06:30 PM – 07:30 PM at Ambedkar Hall is cancelled', $bells('House meeting cancelled')->first()->message);
        $save([$this->kj => ['venue' => 'Tagore Hall', 'date' => '2026-08-28', 'start' => '17:00', 'end' => '18:00']])->assertSessionHasNoErrors();
        $this->post(route('master.election.draw.schedule.publish', ['course' => self::FC]))->assertSessionHasNoErrors();
        $this->assertCount(2 * (count(self::OTS) + 2), $bells('House meeting scheduled'));

        // Once Stage 1 has run, the meeting is done: no cancelling.
        $this->runStage1();
        $this->post(route('master.election.draw.schedule.cancel', ['course' => self::FC, 'house' => $this->kj]))
            ->assertSessionHasErrors(['schedule' => 'Kangchendjunga: Stage 1 has been run; its meeting cannot be cancelled.']);
        $this->flushSession();
        $this->withSession(['user_roles' => ['Super Admin']]);
        $this->get(route('master.election.draw.index', ['course' => self::FC]))->assertOk()->assertSee('Stage 1 run')->assertDontSee('Cancel Schedule');
    }

    // ---- fixture ------------------------------------------------------------------------

    private function seedCourse(): void
    {
        DB::table('course_master')->insert(['pk' => self::FC, 'course_name' => '101st Foundation Course', 'couse_short_name' => '101st FC', 'start_year' => '2026-08-20']);
        DB::table('course_group_type_master')->insert([['pk' => 20, 'type_name' => 'House Group']]);
        $houses = [];
        foreach (['Nanda Devi', 'Kangchendjunga', 'Namcha Barwa', 'Stok Kangri'] as $name) {
            $houses[$name] = (int) DB::table('group_type_master_course_master_map')->insertGetId(['type_name' => 20, 'group_name' => $name, 'course_name' => self::FC]);
        }
        $this->kj = $houses['Kangchendjunga'];

        DB::table('club_society_master')->insert(['pk' => 7, 'club_society_name' => "Officers' Mess", 'active_inactive' => 1]);
        $this->seedDefaultClubMapping(self::FC);
        DB::table('employee_master')->insert([
            ['pk' => self::DN, 'first_name' => 'Radhika', 'last_name' => 'Menon'],
            ['pk' => self::ADN, 'first_name' => 'Alok', 'last_name' => 'Sinha'],
            ['pk' => self::IT_TA, 'first_name' => 'Mohan', 'last_name' => 'Lal'],
        ]);

        foreach (self::OTS as $first => [$pk, $last, $code, $gender]) {
            DB::table('student_master')->insert(['pk' => $pk, 'first_name' => $first, 'last_name' => $last, 'generated_OT_code' => $code, 'gender' => $gender]);
            DB::table('student_course_group_map')->insert(['student_master_pk' => $pk, 'group_type_master_course_master_map_pk' => $this->kj]);
        }

        Setup::createDefaults(self::FC, 1);
        DB::table('election_rule')->where('course_master_pk', self::FC)->update([
            'nomination_open_at'     => '2026-08-25 09:00:00',
            'nomination_close_at'    => '2026-08-27 22:30:00',
            'max_nominations_per_ot' => 2,
        ]);
        DB::table('election_body')->where('house_group_pk', $this->kj)->update(['meeting_venue' => 'Ambedkar Hall']);
        $this->posts = Setup::posts(self::FC)->pluck('pk', 'title')->map(fn ($p) => (int) $p)->all();

        $kjBody = Setup::bodies(self::FC)->firstWhere('house_group_pk', $this->kj);
        $resps  = collect(Setup::responsibilities(self::FC)->get($kjBody->pk));
        Setup::saveStaff(self::FC, [
            $resps->firstWhere('title', "Director's Nominee")->pk           => self::DN,
            $resps->firstWhere('title', "Director's Associate Nominee")->pk => self::ADN,
        ], 1);
    }

    private function createAppTables(): void
    {
        Schema::create('course_master', function ($t) {
            $t->increments('pk');
            $t->string('course_name')->nullable();
            $t->string('couse_short_name')->nullable();
            $t->date('start_year')->nullable();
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
            $t->integer('status')->default(1);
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
        $dir = storage_path('framework/testing/election-draw-views');
        @mkdir("{$dir}/admin/layouts", 0777, true);
        file_put_contents("{$dir}/admin/layouts/master.blade.php", "@yield('setup_content') @stack('scripts')");
        view()->getFinder()->prependLocation($dir);
        view()->getFinder()->flush();
    }
}
