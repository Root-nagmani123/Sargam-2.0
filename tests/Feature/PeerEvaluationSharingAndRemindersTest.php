<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Peer\OtPeerBanner;
use App\Services\Peer\PeerEvaluationNotifier;
use App\Support\PeerNotSubmitted;
use App\Support\PeerReflectionType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Peer Evaluation: reflection response types, drafts, sharing ratings with OTs,
 * and the Not Submitted OTs report.
 *
 * Runs on the dev MySQL database inside a transaction, on a group of three OTs it
 * builds itself from existing student logins.
 */
class PeerEvaluationSharingAndRemindersTest extends TestCase
{
    use DatabaseTransactions;

    private int $groupId;
    private int $eventId;
    private int $columnId;
    private int $radioId;
    private int $checkboxId;
    /** @var array<int, object> id (member row), login (user_credentials.pk), name */
    private array $ots = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('peer_evaluation_drafts')) {
            $this->markTestSkipped('The 2027_01_01 peer evaluation migration has not been run on this database.');
        }

        Mail::fake();
        config(['gupshup.driver' => 'log']);

        $students = DB::table('user_credentials')
            ->join('student_master', 'student_master.pk', '=', 'user_credentials.user_id')
            ->where('user_credentials.user_category', 'S')
            ->where('user_credentials.user_name', '<>', '')
            ->orderByDesc('user_credentials.pk')
            ->limit(3)
            ->get(['user_credentials.pk as login', 'user_credentials.user_name as handle', 'student_master.pk as student', 'student_master.display_name as name']);

        if ($students->count() < 3) {
            $this->markTestSkipped('Needs three student logins.');
        }

        $stamp = ['created_at' => now(), 'updated_at' => now()];
        $courseId = DB::table('course_master')->where('active_inactive', 1)->orderByDesc('end_date')->value('pk');
        $this->eventId = DB::table('peer_events')->insertGetId([
            'event_name' => 'Sharing test event', 'course_id' => $courseId, 'is_active' => 1,
            'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addDays(3)->toDateString(),
        ] + $stamp);
        $this->groupId = DB::table('peer_groups')->insertGetId([
            'group_name' => 'Sharing test group', 'event_id' => $this->eventId, 'course_id' => $courseId,
            'is_active' => 1, 'is_form_active' => 1, 'max_marks' => 10, 'buffer_marks' => 0,
        ] + $stamp);

        $scope = ['course_id' => $courseId, 'event_id' => $this->eventId, 'group_id' => $this->groupId] + $stamp;
        $this->columnId = DB::table('peer_columns')->insertGetId([
            'column_name' => 'Teamwork', 'max_marks' => 10, 'has_remarks' => 1, 'evaluation_type' => 'rate_peers', 'is_visible' => 1,
        ] + $scope);
        $this->radioId = DB::table('peer_reflection_fields')->insertGetId([
            'field_label' => 'Personality', 'is_active' => 1, 'response_type' => 'radio',
            'options' => json_encode(['Good', 'Better', 'Best']), 'is_required' => 1,
        ] + $scope);
        $this->checkboxId = DB::table('peer_reflection_fields')->insertGetId([
            'field_label' => 'Strengths', 'is_active' => 1, 'response_type' => 'checkbox',
            'options' => json_encode(['Leadership', 'Discipline', 'Teamwork']), 'max_select' => 2, 'allow_other' => 1,
        ] + $scope);

        foreach ($students as $i => $student) {
            $this->ots[] = (object) [
                'login' => (int) $student->login,
                'student' => (int) $student->student,
                'name' => 'Sharing OT ' . $i,
                'id' => DB::table('peer_group_members')->insertGetId([
                    'group_id' => $this->groupId, 'member_pk' => $student->student, 'user_id' => $student->handle,
                    'user_name' => 'Sharing OT ' . $i, 'ot_code' => 'ZZ' . $i,
                ] + $stamp),
            ];
        }
    }

    private function as(int $loginPk): self
    {
        return $this->actingAs(User::findOrFail($loginPk));
    }

    private function asAdmin(): self
    {
        $pk = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('user_credentials', 'user_credentials.pk', '=', 'model_has_roles.model_id')
            ->where('roles.name', 'Super Admin')
            ->value('user_credentials.pk');

        return $pk ? $this->as((int) $pk) : $this->markTestSkipped('No Super Admin login.');
    }

    /** OT $from scores both peers. */
    private function submit(int $from, array $extra = [])
    {
        $scores = [];
        $remarks = [];
        foreach ($this->ots as $i => $ot) {
            if ($i !== $from) {
                $scores[$ot->id] = [$this->columnId => 7];
                $remarks[$ot->id] = "Remark from {$from}";
            }
        }

        return $this->as($this->ots[$from]->login)->post(route('peer.store'), array_replace([
            'group_id' => $this->groupId,
            'scores' => $scores,
            'remarks' => $remarks,
            'reflections' => [$this->radioId => 'Better', $this->checkboxId => ['Leadership', PeerReflectionType::OTHER]],
            'reflection_other' => [$this->checkboxId => 'Calm; patient'],
        ], $extra));
    }

    private function reflection(int $fieldId, int $from = 0): ?string
    {
        return DB::table('reflection_responses')->where([
            'group_id' => $this->groupId, 'field_id' => $fieldId, 'evaluator_id' => $this->ots[$from]->login,
        ])->value('description');
    }

    public function test_choice_answers_are_checked_and_stored_as_text(): void
    {
        $this->submit(0, ['reflections' => [$this->radioId => 'Awful']])->assertSessionHas('error');
        $this->submit(0, ['reflections' => [$this->checkboxId => ['Leadership']]])->assertSessionHas('error'); // required radio missing
        $this->submit(0, ['reflections' => [$this->radioId => 'Good', $this->checkboxId => ['Leadership', 'Discipline', 'Teamwork']]])
            ->assertSessionHas('error');
        $this->assertDatabaseMissing('peer_scores', ['group_id' => $this->groupId]);

        $this->submit(0)->assertSessionHas('success');
        $this->assertSame('Better', $this->reflection($this->radioId));
        $this->assertSame('Leadership; Calm, patient', $this->reflection($this->checkboxId));

        $this->as($this->ots[0]->login)->get(route('peer.index', ['group_id' => $this->groupId]))
            ->assertOk()->assertSee('Calm, patient')->assertSee('Select up to 2')->assertDontSee('Save Draft');

        // Unticking everything posts nothing, and clears the stored answer.
        $this->submit(0, ['reflections' => [$this->radioId => 'Good']])->assertSessionHas('success');
        $this->assertNull($this->reflection($this->checkboxId));
    }

    public function test_draft_is_kept_apart_from_submissions(): void
    {
        $this->assertStringContainsString('0 of 2 peers rated', OtPeerBanner::forLogin($this->ots[0]->login)->scope);

        // A draft may be incomplete: one peer scored, the required question blank.
        $this->submit(0, ['save_as' => 'draft', 'reflections' => [], 'scores' => [$this->ots[1]->id => [$this->columnId => 9]]])
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('peer_scores', ['group_id' => $this->groupId]);

        $this->asAdmin(); // the report is scoped to the courses the reader may see
        $row = PeerNotSubmitted::members()->firstWhere('id', $this->ots[0]->id);
        $this->assertSame([PeerNotSubmitted::STARTED, 1, 1], [$row->status, $row->rated, $row->pending]);
        $this->assertSame('In progress', OtPeerBanner::forLogin($this->ots[0]->login)->badge);

        $this->submit(0)->assertSessionHas('success');
        $this->assertDatabaseMissing('peer_evaluation_drafts', ['group_id' => $this->groupId]);
        $this->assertSame('Submitted', OtPeerBanner::forLogin($this->ots[0]->login)->badge);

        $this->submit(0, ['save_as' => 'draft'])->assertSessionHas('error');
    }

    public function test_an_ot_sees_ratings_only_as_far_as_they_are_shared(): void
    {
        $this->submit(1);
        $this->submit(2);
        $me = $this->ots[0];
        $page = fn () => $this->as($me->login)->get(route('peer.user_report', ['groupId' => $this->groupId]))->assertOk();
        $share = fn (array $data) => $this->asAdmin()->postJson(route('admin.peer.reports.share', ['member' => $me->id]), $data)->assertOk();

        $page()->assertSee('have not been shared yet')->assertDontSee('Remark from');

        $share(['is_shared' => 1]);
        $this->assertDatabaseHas('notifications', [
            'type' => PeerEvaluationNotifier::TYPE_SHARED, 'reference_pk' => $this->groupId, 'receiver_user_id' => $me->student,
        ]);
        $page()->assertSee('Ratings you received')->assertSee('Peer 1')->assertSee('Remark from 1')
            ->assertViewHas('received', fn ($rows) => collect($rows)->pluck('peer')->sort()->values()->all() === ['Peer 1', 'Peer 2']);

        $share(['show_evaluators' => 1, 'show_remarks' => 0]);
        $page()->assertDontSee('Remark from')
            ->assertViewHas('received', fn ($rows) => collect($rows)->pluck('peer')->sort()->values()->all() === ['Sharing OT 1', 'Sharing OT 2']);

        $share(['is_shared' => 0]);
        $page()->assertSee('have not been shared yet');

        // An OT cannot share with themselves.
        $this->as($me->login)->postJson(route('admin.peer.reports.share', ['member' => $me->id]), ['is_shared' => 1])->assertForbidden();
    }

    public function test_sharing_with_everyone_needs_an_event(): void
    {
        $this->asAdmin()->postJson(route('admin.peer.reports.share-all'), ['is_shared' => 1])->assertUnprocessable();
        $before = DB::table('peer_group_members')->where('is_shared', 1)->count();

        $courseIsActive = \App\Models\CourseMaster::query()
            ->where('pk', DB::table('peer_groups')->where('id', $this->groupId)->value('course_id'))
            ->tap(fn ($q) => \App\Support\PeerCourseStatusScope::forCourses($q, 'active'))->exists();

        $this->asAdmin()->postJson(route('admin.peer.reports.share-all'), [
            'is_shared' => 1, 'event_filter' => $this->eventId, 'status_filter' => $courseIsActive ? 'active' : 'archive',
        ])->assertOk();
        $this->assertSame($before + 3, DB::table('peer_group_members')->where('is_shared', 1)->count());
    }

    public function test_reminders_reach_only_ots_who_have_not_submitted(): void
    {
        $this->submit(0);
        DB::table('student_master')->where('pk', $this->ots[1]->student)->update(['email' => 'peer-reminder@example.test']);
        $url = route('admin.peer.not-submitted.remind', ['event' => $this->eventId]);
        $send = fn (array $data) => $this->asAdmin()->postJson($url, $data + ['message' => 'Dear {OT Name}, {Event Name}', 'channels' => ['dashboard']]);

        $send(['ids' => [$this->ots[0]->id]])->assertUnprocessable();                 // already submitted
        $send(['ids' => [$this->ots[1]->id], 'channels' => ['sms']])->assertUnprocessable(); // SMS in test mode
        $send([])->assertUnprocessable();                                             // nobody picked

        $send(['ids' => [$this->ots[0]->id, $this->ots[1]->id], 'channels' => ['email', 'dashboard']])
            ->assertOk()->assertJson(['complete' => true]);
        $send(['all' => 1])->assertOk();

        $reminded = DB::table('notifications')->where('type', PeerEvaluationNotifier::TYPE_REMINDER)
            ->where('reference_pk', $this->groupId)->pluck('message', 'receiver_user_id');
        $this->assertEqualsCanonicalizing([$this->ots[1]->student, $this->ots[2]->student], $reminded->keys()->all());
        $this->assertStringContainsString('Sharing test event', $reminded->first());
    }

    public function test_admin_screens_render(): void
    {
        $this->submit(0);
        $event = ['event' => $this->eventId];

        $this->asAdmin()->get(route('admin.peer.not-submitted.index', $event))->assertOk()->assertSee('All not submitted (2)');
        $feed = $this->asAdmin()->get(
            route('admin.peer.not-submitted.index', $event + ['draw' => 1, 'start' => 0, 'length' => 10]),
            ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']
        )->assertOk()->json();
        $this->assertSame(2, $feed['recordsTotal'], json_encode($feed));
        $this->assertArrayNotHasKey('email', $feed['data'][0]);

        $sorted = $this->asAdmin()->get(
            route('admin.peer.not-submitted.index', $event + [
                'draw' => 1, 'start' => 0, 'length' => 1, 'columns' => [['data' => 'ot_code']],
                'order' => [['column' => 0, 'dir' => 'desc']], 'search' => ['value' => 'sharing test'],
            ]),
            ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']
        )->assertOk()->json();
        $this->assertSame(['ZZ2', 2], [$sorted['data'][0]['ot_code'], $sorted['recordsFiltered']]);

        // A search with no match must not read as "everyone has submitted".
        $none = $this->asAdmin()->get(
            route('admin.peer.not-submitted.index', $event + ['draw' => 1, 'start' => 0, 'length' => 10, 'search' => ['value' => 'no such ot']]),
            ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']
        )->assertOk()->json();
        $this->assertSame([2, 0, []], [$none['recordsTotal'], $none['recordsFiltered'], $none['data']]);

        foreach (['csv', 'excel', 'pdf', 'print'] as $format) {
            $this->asAdmin()->get(route('admin.peer.not-submitted.export', ['format' => $format] + $event))->assertOk();
            $this->asAdmin()->get(route('admin.peer.reports.export-detail', ['member' => $this->ots[1]->id, 'format' => $format]))->assertOk();
        }

        $this->asAdmin()->get(route('admin.peer.reports.index', ['event_filter' => $this->eventId]))->assertOk()->assertSee('Results visibility for OTs');
        $this->asAdmin()->get(route('admin.peer.reports.show', ['member' => $this->ots[1]->id]))->assertOk()
            ->assertSee('Personality (Reflection)')->assertSee('Leadership; Calm, patient');
        $this->asAdmin()->get(route('admin.peer.reflection-fields.index'))->assertOk()->assertSee('Response type');
        $this->asAdmin()->get(route('admin.peer.reflection-fields.preview', ['group_id' => $this->groupId]))->assertOk()->assertSee('Choose one');
    }
}
