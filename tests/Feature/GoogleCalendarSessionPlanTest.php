<?php

namespace Tests\Feature;

use App\Models\GcalShareTarget;
use App\Services\GoogleCalendar\AttendeeResolver;
use App\Services\GoogleCalendar\SessionPayloadBuilder;
use App\Services\GoogleCalendar\SessionPlan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\GcalTimetableFixture;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Google Calendar sync, Phase 2: a timetable row becomes the right event for
 * the right people. Reads real reference rows (a group with members, faculty,
 * a venue); every row it adds rolls back. Never calls Google.
 */
class GoogleCalendarSessionPlanTest extends TestCase
{
    use RollsBackAgainstAppDatabase;
    use GcalTimetableFixture;

    private const DAY = '2031-04-15';

    private function builder(array $pilot = [], bool $skipInactive = false, bool $inviteStudents = true): SessionPayloadBuilder
    {
        return new SessionPayloadBuilder(new AttendeeResolver($inviteStudents), 'Asia/Kolkata', $pilot, $skipInactive);
    }

    public function test_a_session_becomes_an_event_for_its_trainees_and_faculty(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);

        $plan = $this->builder()->plansFor([$pk])[$pk];

        $this->assertSame(SessionPlan::SYNC, $plan->action);
        $p = $plan->payload;
        $this->assertSame('GCAL test session', $p->summary);
        $this->assertSame('2031-04-15T09:45:00+05:30', $p->start->toIso8601String());
        $this->assertSame('2031-04-15T10:45:00+05:30', $p->end->toIso8601String());
        $this->assertSame(trim($f['venue_name']), $p->location);

        $expected = array_merge(array_values($f['members']), array_values($f['faculty']));
        foreach ($expected as $email) {
            $this->assertContains(strtolower(trim($email)), $p->attendees);
        }
        $this->assertCount(count($f['members']), $plan->attendees->students);
        $this->assertCount(2, $plan->attendees->faculty, 'teaching (JSON) and supporting (bare pk) faculty');
    }

    public function test_with_trainee_invitations_off_only_faculty_are_guests(): void
    {
        $f = $this->gcalFixture();
        $studentPk = array_key_first($f['members']);
        GcalShareTarget::create([
            'person_type' => GcalShareTarget::PERSON_STUDENT, 'person_pk' => $studentPk,
            'email' => 'ot.manual@gmail.com', 'source' => GcalShareTarget::SOURCE_MANUAL, 'active' => true,
        ]);
        $pk = $this->gcalSession($f);

        $plan = $this->builder(inviteStudents: false)->plansFor([$pk])[$pk];

        $this->assertSame(
            collect($f['faculty'])->map(fn ($e) => strtolower(trim($e)))->sort()->values()->all(),
            $plan->payload->attendees
        );
        $this->assertCount(count($f['members']), $plan->attendees->students, 'trainees are still counted');
    }

    public function test_a_trainee_whose_group_membership_is_inactive_is_not_invited(): void
    {
        $f = $this->gcalFixture();
        if (! $f['outsider']) {
            $this->markTestSkipped('needs a student outside the group');
        }
        DB::table('student_course_group_map')->insert([
            'student_master_pk' => $f['outsider'],
            'group_type_master_course_master_map_pk' => $f['group'],
            'active_inactive' => 0,
        ]);
        $pk = $this->gcalSession($f);

        $plan = $this->builder()->plansFor([$pk])[$pk];

        $this->assertArrayNotHasKey($f['outsider'], $plan->attendees->students);
        $this->assertNotContains($pk, $this->builder()->timetablePksForStudent($f['outsider'], CarbonImmutable::parse(self::DAY), CarbonImmutable::parse(self::DAY)));
        $this->assertContains($pk, $this->builder()->timetablePksForStudent(array_key_first($f['members']), CarbonImmutable::parse(self::DAY), CarbonImmutable::parse(self::DAY)));
    }

    public function test_a_manual_address_is_added_and_a_switched_off_own_address_is_dropped(): void
    {
        $f = $this->gcalFixture();
        [$teaching] = array_keys($f['faculty']);
        $studentPk = array_key_first($f['members']);

        GcalShareTarget::create([
            'person_type' => GcalShareTarget::PERSON_STUDENT, 'person_pk' => $studentPk,
            'email' => 'Extra.Address@Gmail.com', 'source' => GcalShareTarget::SOURCE_MANUAL, 'active' => true,
        ]);
        GcalShareTarget::create([
            'person_type' => GcalShareTarget::PERSON_FACULTY, 'person_pk' => $teaching,
            'email' => $f['faculty'][$teaching], 'source' => GcalShareTarget::SOURCE_AUTO, 'active' => false,
        ]);
        $pk = $this->gcalSession($f);

        $guests = $this->builder()->plansFor([$pk])[$pk]->payload->attendees;

        $this->assertContains('extra.address@gmail.com', $guests);
        $this->assertNotContains(strtolower(trim($f['faculty'][$teaching])), $guests);
    }

    public function test_deleted_unreadable_outside_pilot_and_inactive_sessions_are_not_synced(): void
    {
        $f = $this->gcalFixture();
        $unreadable = $this->gcalSession($f, ['class_session' => 'TBD']);
        $inactive = $this->gcalSession($f, ['active_inactive' => 2]);
        $gone = (int) DB::table('timetable')->max('pk') + 1000;

        $plans = $this->builder()->plansFor([$unreadable, $inactive, $gone]);
        $this->assertSame(SessionPlan::SKIP, $plans[$unreadable]->action);
        $this->assertSame(SessionPlan::SYNC, $plans[$inactive]->action, 'by default Google mirrors the portal, which shows inactive rows');
        $this->assertSame(SessionPlan::CANCEL, $plans[$gone]->action);

        $this->assertSame(SessionPlan::CANCEL, $this->builder([], true)->plansFor([$inactive])[$inactive]->action);
        $outside = $this->builder([$f['course'] + 100000])->plansFor([$inactive])[$inactive];
        $this->assertSame(SessionPlan::SKIP, $outside->action);
        $this->assertTrue($outside->quiet);
    }

    public function test_the_date_window_respects_the_pilot_list(): void
    {
        $f = $this->gcalFixture();
        $pk = $this->gcalSession($f);
        $day = CarbonImmutable::parse(self::DAY);

        $this->assertContains($pk, $this->builder()->timetablePksBetween($day, $day));
        $this->assertNotContains($pk, $this->builder([$f['course'] + 100000])->timetablePksBetween($day, $day));
    }
}
