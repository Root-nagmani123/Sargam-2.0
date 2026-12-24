<?php

namespace Tests\Feature;

use App\Jobs\SyncTimetableEventJob;
use App\Models\GcalFeedToken;
use App\Models\GcalShareLog;
use App\Models\GcalShareTarget;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\GcalTimetableFixture;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Google Calendar sync, Phase 6: "Share to Google Calendar" on My Timetable.
 * A person shares only their own timetable; faculty add further guests, an
 * Officer Trainee gets their own link and can email per-address links.
 */
class GoogleCalendarShareTest extends TestCase
{
    use RollsBackAgainstAppDatabase {
        setUp as openRollbackTransaction;
    }
    use GcalTimetableFixture;

    protected function setUp(): void
    {
        $this->openRollbackTransaction();
        config(['gcal.enabled' => true, 'gcal.feed.enabled' => true, 'gcal.pilot_course_ids' => []]);
        Cache::flush();
        Mail::fake();
    }

    /** @return array{0: User, 1: int, 2: string} login, faculty pk, faculty email */
    private function facultyLogin(): array
    {
        $row = DB::table('user_credentials as u')
            ->join('faculty_master as f', 'f.employee_master_pk', '=', 'u.user_id')
            ->where('f.email_id', 'like', '%@%.%')
            ->where(fn ($q) => $q->whereNull('u.user_category')->orWhere('u.user_category', '!=', 'S'))
            ->orderBy('u.pk')
            ->first(['u.pk as user_pk', 'f.pk as faculty_pk', 'f.email_id']);
        if (! $row) {
            $this->markTestSkipped('needs a login linked to a faculty record');
        }

        return [User::findOrFail($row->user_pk), (int) $row->faculty_pk, (string) $row->email_id];
    }

    private function asFaculty(User $user)
    {
        return $this->as($user, ['Faculty']);
    }

    private function asTrainee(User $user)
    {
        return $this->as($user, []);
    }

    public function test_faculty_status_shows_their_own_address(): void
    {
        [$user, , $email] = $this->facultyLogin();

        $this->asFaculty($user)->getJson(route('calendar.gcal.status'))
            ->assertOk()
            ->assertJson(['available' => true, 'type' => 'faculty', 'own_email' => trim($email), 'shares' => []]);
    }

    public function test_a_faculty_share_adds_a_guest_and_resyncs_their_coming_sessions(): void
    {
        Queue::fake();
        [$user, $facultyPk] = $this->facultyLogin();
        $f = $this->gcalFixture();
        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->addDay()->toDateString();
        $mine = $this->gcalSession($f, ['START_DATE' => $tomorrow, 'END_DATE' => $tomorrow, 'faculty_master' => json_encode([(string) $facultyPk])]);

        $this->asFaculty($user)->postJson(route('calendar.gcal.share'), ['email' => 'Faculty.Home@Gmail.com'])->assertOk();

        $target = GcalShareTarget::where('person_type', 'faculty')->where('person_pk', $facultyPk)->firstOrFail();
        $this->assertSame('faculty.home@gmail.com', $target->email);
        $this->assertSame('manual', $target->source);
        $this->assertTrue($target->active);
        Queue::assertPushed(SyncTimetableEventJob::class, fn ($job) => $job->timetablePk === $mine && $job->trigger === 'manual');
        $this->assertTrue(GcalShareLog::where('share_target_id', $target->id)->where('action', 'share')->where('status', 'success')->exists());
    }

    public function test_faculty_share_refusals(): void
    {
        Queue::fake();
        [$user, $facultyPk, $email] = $this->facultyLogin();
        $client = $this->asFaculty($user);

        $client->postJson(route('calendar.gcal.share'), ['email' => 'not-an-email'])->assertStatus(422);
        $client->postJson(route('calendar.gcal.share'), ['email' => strtoupper(trim($email))])->assertStatus(422)
            ->assertJsonFragment(['message' => 'Your registered address already receives your sessions.']);

        $client->postJson(route('calendar.gcal.share'), ['email' => 'one@gmail.com'])->assertOk();
        $client->postJson(route('calendar.gcal.share'), ['email' => 'one@gmail.com'])->assertStatus(422);

        foreach (['two', 'three', 'four', 'five'] as $n) {
            $client->postJson(route('calendar.gcal.share'), ['email' => $n.'@gmail.com'])->assertOk();
        }
        $client->postJson(route('calendar.gcal.share'), ['email' => 'six@gmail.com'])->assertStatus(422);
        $this->assertSame(5, GcalShareTarget::where('person_pk', $facultyPk)->where('active', true)->count());
    }

    public function test_a_faculty_member_can_remove_their_share_but_not_someone_elses(): void
    {
        Queue::fake();
        [$user, $facultyPk] = $this->facultyLogin();
        $mine = GcalShareTarget::create(['person_type' => 'faculty', 'person_pk' => $facultyPk, 'email' => 'mine@gmail.com', 'source' => 'manual', 'active' => true]);
        $theirs = GcalShareTarget::create(['person_type' => 'faculty', 'person_pk' => $facultyPk + 1000000, 'email' => 'theirs@gmail.com', 'source' => 'manual', 'active' => true]);

        $this->asFaculty($user)->deleteJson(route('calendar.gcal.unshare', $theirs->id))->assertNotFound();
        $this->asFaculty($user)->deleteJson(route('calendar.gcal.unshare', $mine->id))->assertOk();

        $this->assertFalse($mine->fresh()->active);
        $this->assertNotNull($mine->fresh()->revoked_at);
        $this->assertTrue($theirs->fresh()->active);
    }

    public function test_faculty_sharing_waits_for_the_switch(): void
    {
        config(['gcal.enabled' => false]);
        [$user] = $this->facultyLogin();

        $this->asFaculty($user)->getJson(route('calendar.gcal.status'))->assertJson(['available' => false]);
        $this->asFaculty($user)->postJson(route('calendar.gcal.share'), ['email' => 'x@gmail.com'])->assertStatus(409);
    }

    public function test_a_trainee_gets_their_own_link_and_a_google_button(): void
    {
        $ot = $this->officerTrainee();

        $data = $this->asTrainee($ot)->getJson(route('calendar.gcal.status'))
            ->assertOk()
            ->assertJson(['available' => true, 'type' => 'student'])
            ->json();

        $this->assertMatchesRegularExpression('#/api/calendar-feed/[a-f0-9]{40}\.ics$#', $data['feed_url']);
        $this->assertStringStartsWith('https://calendar.google.com/calendar/render?cid=webcal%3A%2F%2F', $data['google_url']);
        $this->get(parse_url($data['feed_url'], PHP_URL_PATH))->assertOk();
    }

    public function test_a_trainee_share_emails_its_own_link_which_dies_when_removed(): void
    {
        $ot = $this->officerTrainee();
        $own = $this->asTrainee($ot)->getJson(route('calendar.gcal.status'))->json('feed_url');

        $this->asTrainee($ot)->postJson(route('calendar.gcal.share'), ['email' => 'parent@gmail.com'])->assertOk();

        $target = GcalShareTarget::where('person_type', 'student')->where('email', 'parent@gmail.com')->firstOrFail();
        $shared = GcalFeedToken::where('share_target_id', $target->id)->whereNull('revoked_at')->first();
        $this->assertNotNull($shared, 'the address got a link of its own');
        $this->assertTrue(
            GcalShareLog::where('share_target_id', $target->id)->where('action', 'share')->where('status', 'success')->exists(),
            'the email step ran after the response and was logged'
        );

        $this->asTrainee($ot)->deleteJson(route('calendar.gcal.unshare', $target->id))->assertOk();

        $this->assertNotNull($shared->fresh()->revoked_at, 'the shared link is revoked');
        $this->get(parse_url($own, PHP_URL_PATH))->assertOk();
    }

    public function test_a_trainee_can_replace_their_link(): void
    {
        $ot = $this->officerTrainee();
        $old = $this->asTrainee($ot)->getJson(route('calendar.gcal.status'))->json('feed_url');

        $new = $this->asTrainee($ot)->postJson(route('calendar.gcal.reset-link'))->assertOk()->json('feed_url');

        $this->assertNotSame($old, $new);
        $this->get(parse_url($old, PHP_URL_PATH))->assertNotFound();
        $this->get(parse_url($new, PHP_URL_PATH))->assertOk();
    }

    public function test_only_trainees_and_faculty_may_use_it(): void
    {
        $other = DB::table('user_credentials')
            ->where('user_category', 'E')
            ->whereNotIn('user_id', DB::table('faculty_master')->whereNotNull('employee_master_pk')->pluck('employee_master_pk'))
            ->value('pk');
        if (! $other) {
            $this->markTestSkipped('needs a staff login that is not faculty');
        }

        $this->as(User::findOrFail($other), ['Admin'])->getJson(route('calendar.gcal.status'))->assertForbidden();
        $this->as(User::findOrFail($other), ['Admin'])->postJson(route('calendar.gcal.share'), ['email' => 'x@gmail.com'])->assertForbidden();

        [$faculty] = $this->facultyLogin();
        $this->asFaculty($faculty)->postJson(route('calendar.gcal.reset-link'))->assertForbidden();
    }

    public function test_the_button_shows_on_the_right_page_for_the_right_person(): void
    {
        $ot = $this->officerTrainee();
        $this->asTrainee($ot)->get(route('calendar.ot.index'))->assertOk()->assertSee('id="gcalShareBtn"', false);

        config(['gcal.feed.enabled' => false]);
        $this->asTrainee($ot)->get(route('calendar.ot.index'))->assertOk()->assertDontSee('id="gcalShareBtn"', false);

        [$faculty] = $this->facultyLogin();
        $this->asFaculty($faculty)->get(route('calendar.index'))->assertOk()->assertSee('id="gcalShareBtn"', false);

        config(['gcal.enabled' => false]);
        $this->asFaculty($faculty)->get(route('calendar.index'))->assertOk()->assertDontSee('id="gcalShareBtn"', false);
    }
}
