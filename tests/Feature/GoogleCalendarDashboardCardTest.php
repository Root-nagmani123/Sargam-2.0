<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Dashboard → "Google Calendar sync" card: faculty and Officer Trainees see
 * where their sessions go and can add a Gmail ID; nobody else sees it.
 */
class GoogleCalendarDashboardCardTest extends TestCase
{
    use RollsBackAgainstAppDatabase {
        setUp as openRollbackTransaction;
    }

    protected function setUp(): void
    {
        $this->openRollbackTransaction();
        config(['gcal.enabled' => true, 'gcal.feed.enabled' => true]);
        Cache::flush();
    }

    private function facultyUser(): User
    {
        $pk = DB::table('user_credentials as u')
            ->join('faculty_master as f', 'f.employee_master_pk', '=', 'u.user_id')
            ->where(fn ($q) => $q->whereNull('u.user_category')->orWhere('u.user_category', '!=', 'S'))
            ->orderBy('u.pk')
            ->value('u.pk');
        if (! $pk) {
            $this->markTestSkipped('needs a login linked to a faculty record');
        }

        return User::findOrFail($pk);
    }

    public function test_faculty_see_the_card_with_the_share_modal_but_no_second_button(): void
    {
        $this->as($this->facultyUser(), ['Faculty'])->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('id="dashboard-gcal-card"', false)
            ->assertSee('id="gcalShareModal"', false)
            ->assertSee('Add Gmail ID')
            ->assertSee('Your sessions are sent as Google Calendar invitations to:')
            ->assertDontSee('id="gcalShareBtn"', false);
    }

    public function test_faculty_do_not_see_it_when_sync_is_off(): void
    {
        config(['gcal.enabled' => false]);

        $this->as($this->facultyUser(), ['Faculty'])->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('id="dashboard-gcal-card"', false);
    }

    public function test_trainees_see_it_only_when_their_feed_is_on(): void
    {
        $ot = $this->officerTrainee();

        $this->as($ot, [])->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('id="dashboard-gcal-card"', false)
            ->assertSee('Add to Google Calendar');

        config(['gcal.feed.enabled' => false]);
        $this->as($ot, [])->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('id="dashboard-gcal-card"', false);
    }

    public function test_staff_who_are_not_faculty_do_not_see_it(): void
    {
        $pk = DB::table('user_credentials')
            ->where('user_category', 'E')
            ->whereNotIn('user_id', DB::table('faculty_master')->whereNotNull('employee_master_pk')->pluck('employee_master_pk'))
            ->value('pk');
        if (! $pk) {
            $this->markTestSkipped('needs a staff login that is not faculty');
        }

        $this->as(User::findOrFail($pk), ['Admin'])->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('id="dashboard-gcal-card"', false);
    }
}
