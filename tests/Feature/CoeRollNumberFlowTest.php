<?php

namespace Tests\Feature;

use App\Models\COE\RollNumber;
use App\Models\COE\RollNumberAllocation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * COE → Roll Numbers: generate, regenerate, freeze, the freeze lock on edit / delete /
 * regenerate, and notify. Runs against the development database (see phpunit.xml) inside
 * a transaction, on the first course + batch that has participants and no allocation yet.
 */
class CoeRollNumberFlowTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private int $course;

    private int $batch;

    private int $participants;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::where('user_category', '!=', 'S')->first();
        $cohort = DB::table('student_master as sm')
            ->leftJoin('coe_roll_number_allocations as rna', fn ($j) => $j
                ->on('rna.course_master_pk', '=', 'sm.course_master_pk')->on('rna.batch', '=', 'sm.batch'))
            ->whereNull('rna.pk')
            ->whereNotNull('sm.course_master_pk')
            ->whereNotNull('sm.batch')
            ->where('sm.batch', '>', 0)
            ->groupBy('sm.course_master_pk', 'sm.batch')
            ->havingRaw('count(*) between 5 and 2000')
            ->orderByDesc(DB::raw('count(*)'))
            ->first(['sm.course_master_pk', 'sm.batch', DB::raw('count(*) as n')]);

        if ($admin === null || $cohort === null) {
            $this->markTestSkipped('No non-OT user, or no course + batch without roll numbers.');
        }

        $this->admin = $admin;
        $this->course = (int) $cohort->course_master_pk;
        $this->batch = (int) $cohort->batch;
        $this->participants = (int) $cohort->n;

        // Roll numbers are generated only for a running course.
        DB::table('course_master')->where('pk', $this->course)
            ->update(['active_inactive' => 1, 'end_date' => now()->addYear()->toDateString()]);
    }

    public function test_an_archived_course_is_refused(): void
    {
        DB::table('course_master')->where('pk', $this->course)
            ->update(['end_date' => now()->subDay()->toDateString()]);

        $this->generate()->assertStatus(422)
            ->assertJsonPath('message', 'Roll numbers can be generated only for an active course.');
        $this->assertSame(0, DB::table('coe_roll_number_allocations')
            ->where('course_master_pk', $this->course)->where('batch', $this->batch)->count());

        $this->actingAs($this->admin)->get(route('admin.coe.roll-number.index'))
            ->assertOk()->assertViewHas('activeCourses', fn ($courses) => ! $courses->contains('pk', $this->course));
    }

    private function generate(array $overrides = [])
    {
        return $this->actingAs($this->admin)->postJson(route('admin.coe.roll-number.generate'), $overrides + [
            'course' => $this->course,
            'batch' => $this->batch,
            'prefix' => 'TST',
            'start_number' => '001',
            'strategy' => RollNumberAllocation::STRATEGY_ALLOCATION_RULES,
            'rules' => ['avoid_same_service'],
        ]);
    }

    private function rows()
    {
        $allocation = RollNumberAllocation::where('course_master_pk', $this->course)->where('batch', $this->batch)->firstOrFail();

        return RollNumber::where('roll_number_allocation_pk', $allocation->pk)->orderBy('serial_number')->get();
    }

    public function test_generate_numbers_every_participant_once(): void
    {
        $this->generate()->assertOk()->assertJsonPath('written', $this->participants);

        $rows = $this->rows();
        $this->assertCount($this->participants, $rows);
        $this->assertSame($this->participants, $rows->pluck('roll_number')->unique()->count());
        $this->assertSame($this->participants, $rows->pluck('student_master_pk')->unique()->count());
        $this->assertSame('TST-001', $rows->first()->roll_number);
        $this->assertTrue($rows->every(fn ($r) => (int) $r->status === RollNumber::STATUS_GENERATED));
    }

    public function test_generate_rejects_a_bad_prefix_and_writes_nothing(): void
    {
        $this->generate(['prefix' => 'T S#'])->assertStatus(422);

        $this->assertFalse(RollNumberAllocation::where('course_master_pk', $this->course)->where('batch', $this->batch)->exists());
    }

    public function test_regenerate_replaces_the_run_before_any_freeze(): void
    {
        $this->generate()->assertOk();
        $this->generate(['prefix' => 'NEW', 'start_number' => '0101'])->assertOk();

        $rows = $this->rows();
        $this->assertCount($this->participants, $rows);
        $this->assertSame('NEW-0101', $rows->first()->roll_number);
    }

    public function test_freezing_freezes_only_the_selected_roll_numbers(): void
    {
        $this->generate()->assertOk();
        $rows = $this->rows();
        $picked = $rows->first();
        $other = $rows->last();
        $allocation = fn () => RollNumberAllocation::where('course_master_pk', $this->course)->where('batch', $this->batch)->firstOrFail();

        $this->actingAs($this->admin)->postJson(route('admin.coe.roll-number.freeze'), ['ids' => [$picked->pk]])
            ->assertOk()->assertJsonPath('frozen', 1)->assertJsonPath('frozen_ids', [$picked->pk]);

        // Only the one selected: the rest stay pending, and the run is not frozen yet.
        $this->assertSame($this->participants - 1, RollNumber::whereIn('pk', $rows->pluck('pk'))->where('status', RollNumber::STATUS_GENERATED)->count());
        $this->assertFalse($allocation()->isFrozen());

        // Idempotent: freezing it again changes nothing.
        $this->actingAs($this->admin)->postJson(route('admin.coe.roll-number.freeze'), ['ids' => [$picked->pk]])
            ->assertOk()->assertJsonPath('frozen', 0);

        // The frozen number is locked; the others can still be corrected.
        $this->actingAs($this->admin)->putJson(route('admin.coe.roll-number.update', $picked->pk), ['prefix' => 'X', 'number' => '9'])
            ->assertStatus(422);
        $this->actingAs($this->admin)->deleteJson(route('admin.coe.roll-number.destroy', $picked->pk))->assertStatus(422);
        $this->assertSame($picked->roll_number, RollNumber::find($picked->pk)->roll_number);
        $this->actingAs($this->admin)->putJson(route('admin.coe.roll-number.update', $other->pk), ['prefix' => 'ZZQ', 'number' => '991'])
            ->assertOk();

        // A run with a frozen number cannot be regenerated.
        $this->generate()->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'cannot be regenerated'));

        // Once every number is frozen, the run is marked frozen.
        $this->actingAs($this->admin)->postJson(route('admin.coe.roll-number.freeze'), ['ids' => $rows->pluck('pk')->all()])
            ->assertOk()->assertJsonPath('frozen', $this->participants - 1);
        $this->assertTrue($allocation()->isFrozen());
    }

    public function test_freezing_notifies_each_ot_once(): void
    {
        $this->generate()->assertOk();
        $rows = $this->rows();
        $withLogin = DB::table('user_credentials')->where('user_category', 'S')
            // One notification per OT, even for an OT with two login rows.
            ->whereIn('user_id', $rows->pluck('student_master_pk'))->distinct()->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        if ($withLogin === []) {
            $this->markTestSkipped('No participant in the cohort has an OT login.');
        }

        $sent = fn () => DB::table('notifications')->where('type', 'coe_roll_number')
            ->whereIn('reference_pk', $rows->pluck('pk'))->count();

        // Freeze works per roll number: select them all.
        $this->actingAs($this->admin)->postJson(route('admin.coe.roll-number.freeze'), ['ids' => $rows->pluck('pk')->all()])
            ->assertOk()->assertJsonPath('notified', count($withLogin));
        $this->assertSame(count($withLogin), $sent());

        // The OT's own bell reads notifications by their login id.
        $sample = $rows->firstWhere('student_master_pk', $withLogin[0]);
        $this->assertTrue(DB::table('notifications')->where('receiver_user_id', $withLogin[0])
            ->where('type', 'coe_roll_number')->where('message', 'like', '%' . $sample->roll_number . '%')->exists());

        // Freezing again freezes nothing and sends nothing.
        $this->actingAs($this->admin)->postJson(route('admin.coe.roll-number.freeze'), ['ids' => [$rows->last()->pk]])
            ->assertOk()->assertJsonPath('notified', 0);
        $this->assertSame(count($withLogin), $sent());
    }

    public function test_notify_sends_only_frozen_numbers(): void
    {
        $this->generate()->assertOk();
        $rows = $this->rows();

        $this->actingAs($this->admin)->postJson(route('admin.coe.roll-number.notify'), ['ids' => [$rows->first()->pk]])
            ->assertStatus(422);

        // Freeze a handful that have an OT login, so notifications have somewhere to go.
        $withLogin = DB::table('user_credentials')->where('user_category', 'S')
            ->whereIn('user_id', $rows->pluck('student_master_pk'))->pluck('user_id')->map(fn ($id) => (int) $id);
        if ($withLogin->isEmpty()) {
            $this->markTestSkipped('No participant in the cohort has an OT login.');
        }
        $ids = $rows->whereIn('student_master_pk', $withLogin->take(3)->all())->pluck('pk')->all();

        $this->actingAs($this->admin)->postJson(route('admin.coe.roll-number.freeze'), ['ids' => $ids])->assertOk();

        $before = DB::table('notifications')->where('type', 'coe_roll_number')->count();
        $this->actingAs($this->admin)->postJson(route('admin.coe.roll-number.notify'), ['ids' => $ids])->assertOk();

        $this->assertSame($before + count($ids), DB::table('notifications')->where('type', 'coe_roll_number')->count());
        $sample = RollNumber::find($ids[0]);
        $this->assertTrue(DB::table('notifications')->where('type', 'coe_roll_number')
            ->where('reference_pk', $sample->pk)->where('message', 'like', '%' . $sample->roll_number . '%')->exists());
    }

    public function test_index_and_participants_render(): void
    {
        $this->generate()->assertOk();

        $this->actingAs($this->admin)->get(route('admin.coe.roll-number.index'))->assertOk();
        $this->actingAs($this->admin)
            ->getJson(route('admin.coe.roll-number.participants', ['course' => $this->course, 'batch' => $this->batch]))
            ->assertOk();
    }

    public function test_the_cached_list_follows_every_change(): void
    {
        $this->generate()->assertOk();
        $picked = $this->rows()->first();
        $state = fn () => collect($this->actingAs($this->admin)->get(route('admin.coe.roll-number.index'))
            ->assertOk()->viewData('rows'))->firstWhere('roll_pk', $picked->pk)['state'] ?? null;

        // First load fills the cache, the second is served from it: the same list.
        $this->assertSame('generated', $state());
        $this->assertSame('generated', $state());

        // A write on this screen bumps the epoch: the next load shows it.
        $this->actingAs($this->admin)->postJson(route('admin.coe.roll-number.freeze'), ['ids' => [$picked->pk]])->assertOk();
        $this->assertSame('frozen', $state());

        // A change made elsewhere moves the source fingerprint: also shown at once.
        RollNumber::where('pk', $picked->pk)->delete();
        $this->assertNull($state());
    }

    public function test_generate_shows_how_many_ots_it_will_number(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.coe.roll-number.index'))->assertOk();
        $response->assertSee('id="rnGenOtCount"', false);

        // The count Generate shows for the course + batch is the number of roll numbers it writes.
        $shown = $response->viewData('courseBatchCounts')[$this->course][$this->batch] ?? null;
        $this->generate()->assertOk();
        $this->assertSame($this->rows()->count(), $shown);
    }

    public function test_without_a_service_batch_generate_numbers_every_ot_of_the_course(): void
    {
        // A course whose OTs sit in several service batches and that has no roll numbers yet.
        $cohorts = \App\Services\COE\CourseParticipants::cohorts()->groupBy('course_master_pk')
            ->filter(fn ($list, $course) => $list->count() > 1 && $list->sum('n') <= 2000
                && ! DB::table('coe_roll_number_allocations')->where('course_master_pk', $course)->exists());
        if ($cohorts->isEmpty()) {
            $this->markTestSkipped('No course with OTs in several service batches and no roll numbers.');
        }
        $course = (int) $cohorts->keys()->first();
        $total = (int) $cohorts->first()->sum('n');
        DB::table('course_master')->where('pk', $course)
            ->update(['active_inactive' => 1, 'end_date' => now()->addYear()->toDateString()]);

        // The page's per-batch counts add up to the course's OTs (what "All" shows).
        $counts = $this->actingAs($this->admin)->get(route('admin.coe.roll-number.index'))
            ->assertOk()->viewData('courseBatchCounts')[$course];
        $this->assertSame($total, array_sum($counts));

        $this->generate(['course' => $course, 'batch' => ''])->assertOk()->assertJsonPath('written', $total);

        // One number per OT, one sequence over the course, filed under each OT's own batch.
        $numbers = DB::table('coe_roll_numbers as rn')
            ->join('coe_roll_number_allocations as a', 'a.pk', '=', 'rn.roll_number_allocation_pk')
            ->where('a.course_master_pk', $course)
            ->get(['rn.student_master_pk', 'rn.serial_number', 'a.batch']);
        $this->assertCount($total, $numbers);
        $this->assertSame($total, $numbers->pluck('student_master_pk')->unique()->count());
        $this->assertSame(range(1, $total), $numbers->pluck('serial_number')->map(fn ($n) => (int) $n)->sort()->values()->all());
        $this->assertSame(count($counts), $numbers->pluck('batch')->unique()->count());

        // Add Single Record lists the whole course without a batch too.
        $this->actingAs($this->admin)->getJson(route('admin.coe.roll-number.participants', ['course' => $course]))
            ->assertOk()->assertJsonCount($total, 'data');
    }
}
