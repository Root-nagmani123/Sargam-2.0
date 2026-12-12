<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Notice audience targeting (PR #334 F-008, F-009, F-014).
 *
 * department_master holds pk 0 (NIAR). A notice aimed at NIAR must store a D
 * row for 0 and reach NIAR's staff only — not every department, which is what
 * "no D rows" means to the feed. The notice and its audience rows are written
 * atomically, and rolling back the backfill migration must not strip audiences.
 */
class NoticeAudienceTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    private const NIAR = 0;

    private function postStaffNotice(array $departments, string $title, ?UploadedFile $document = null)
    {
        return $this->as($this->staffWithRole('Super Admin'), ['Super Admin'])
            ->post(route('admin.notice.store'), $this->staffNoticePayload($departments, $title, $document));
    }

    private function staffNoticePayload(array $departments, string $title, ?UploadedFile $document = null): array
    {
        return array_filter([
            'notice_title' => $title,
            'description' => 'audience probe',
            'notice_type' => 'Office notice',
            'display_date' => now()->toDateString(),
            'expiry_date' => now()->addDays(10)->toDateString(),
            'target_audience' => 'Staff/Faculty',
            'department_master_pks' => $departments,
            'staff_scope' => 'all',
            'document' => $document,
        ], fn ($value) => $value !== null);
    }

    /** Notice pks the staff login sees in its live feed. */
    private function feedFor(User $employee): array
    {
        $this->actingAs($employee);
        session(['user_roles' => []]);

        return notice_feed_query_by_role('live')->pluck('notices_notification.pk')->map(fn ($pk) => (int) $pk)->all();
    }

    private function employeeLogin(?int $departmentPk = null): User
    {
        $row = DB::table('user_credentials as u')
            ->join('employee_master as e', 'e.pk', '=', 'u.user_id')
            ->where('u.user_category', 'E')
            ->where('e.department_master_pk', '>', 0)
            ->orderBy('u.pk')
            ->first(['u.pk', 'e.pk as employee_pk']);

        if (! $row) {
            $this->markTestSkipped('no staff login with a department');
        }

        if ($departmentPk !== null) {
            DB::table('employee_master')->where('pk', $row->employee_pk)->update(['department_master_pk' => $departmentPk]);
        }

        return User::findOrFail($row->pk);
    }

    public function test_a_niar_only_notice_stores_department_zero_and_reaches_only_niar(): void
    {
        if (! DB::table('department_master')->where('pk', self::NIAR)->exists()) {
            $this->markTestSkipped('department_master has no pk 0 row');
        }

        $title = 'NIAR probe ' . Str::random(8);
        $this->postStaffNotice([(string) self::NIAR], $title)->assertSessionHasNoErrors()->assertRedirect();

        $notice = DB::table('notices_notification')->where('notice_title', $title)->first();
        $this->assertNotNull($notice, 'the notice must be created');
        DB::table('notices_notification')->where('pk', $notice->pk)->update(['active_inactive' => 1]);

        $this->assertTrue(
            DB::table('notice_audience_map')->where('notices_notification_pk', $notice->pk)
                ->where('audience_type', 'D')->where('reference_pk', self::NIAR)->exists(),
            'department 0 must be stored as a D row, not dropped'
        );

        $outsider = $this->employeeLogin();
        $this->assertNotContains((int) $notice->pk, $this->feedFor($outsider), 'a non-NIAR employee must not see a NIAR-only notice');

        $niarStaff = $this->employeeLogin(self::NIAR);
        $this->assertContains((int) $notice->pk, $this->feedFor($niarStaff), 'NIAR staff must see their notice');
    }

    public function test_scalar_audience_backfill_includes_department_zero(): void
    {
        if (! DB::table('department_master')->where('pk', self::NIAR)->exists()) {
            $this->markTestSkipped('department_master has no pk 0 row');
        }

        $author = $this->staffWithRole('Super Admin');
        $noticePk = DB::table('notices_notification')->insertGetId([
            'notice_title' => 'NIAR scalar backfill ' . Str::random(8),
            'description' => 'legacy scalar audience',
            'notice_type' => 'Office notice',
            'display_date' => now()->toDateString(),
            'expiry_date' => now()->addDays(10)->toDateString(),
            'target_audience' => 'Staff/Faculty',
            'department_master_pk' => self::NIAR,
            'active_inactive' => 1,
            'created_by' => $author->pk,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_09_28_120000_backfill_notice_audience_map_scalars.php');
        $migration->up();
        $migration->up();

        $this->assertSame(1, DB::table('notice_audience_map')
            ->where('notices_notification_pk', $noticePk)
            ->where('audience_type', 'D')
            ->where('reference_pk', self::NIAR)
            ->count());
    }

    public function test_notice_attachment_is_available_to_audience_members_but_not_other_categories(): void
    {
        $recipient = $this->employeeLogin();
        $department = (int) DB::table('employee_master')
            ->join('user_credentials', 'user_credentials.user_id', '=', 'employee_master.pk')
            ->where('user_credentials.pk', $recipient->pk)
            ->value('employee_master.department_master_pk');
        if ($department < 0) {
            $this->markTestSkipped('recipient has no valid department');
        }

        $title = 'Private notice attachment ' . Str::random(8);
        $this->postStaffNotice([(string) $department], $title)->assertSessionHasNoErrors();
        $notice = DB::table('notices_notification')->where('notice_title', $title)->first();
        $this->assertNotNull($notice);

        $path = 'notice_docs/' . Str::random(24) . '.pdf';
        DB::table('notices_notification')->where('pk', $notice->pk)->update(['document' => $path]);
        Storage::fake('private');
        Storage::disk('private')->put($path, '%PDF-private-notice');

        Auth::logout();
        $this->get(route('admin.notice.attachment', $notice->pk))->assertRedirect();

        $this->as($recipient, [])->get(route('admin.notice.attachment', $notice->pk))->assertOk();

        $trainee = $this->officerTrainee();
        $this->as($trainee, ['Student-OT'])
            ->get(route('admin.notice.attachment', $notice->pk))
            ->assertNotFound();
    }

    /**
     * A staff login that may not author notices. The first staff logins on the dev
     * databases all hold the authoring menu, and the author-only middleware passes
     * them whether or not markRead is exempt from it (PR #394 F-003).
     */
    private function nonAuthorEmployeeLogin(): User
    {
        $pks = DB::table('user_credentials as u')
            ->join('employee_master as e', 'e.pk', '=', 'u.user_id')
            ->where('u.user_category', 'E')
            ->where('e.department_master_pk', '>', 0)
            ->orderBy('u.pk')
            ->pluck('u.pk');

        foreach ($pks as $pk) {
            $this->actingAs($user = User::findOrFail($pk));
            session(['user_roles' => []]);
            if (! canAuthorNotices()) {
                return $user;
            }
        }

        $this->markTestSkipped('no staff login without the notice authoring menu');
    }

    public function test_only_an_audience_member_can_mark_a_notice_read_and_marking_twice_keeps_one_row(): void
    {
        $recipient = $this->nonAuthorEmployeeLogin();
        $department = (int) DB::table('employee_master')
            ->join('user_credentials', 'user_credentials.user_id', '=', 'employee_master.pk')
            ->where('user_credentials.pk', $recipient->pk)
            ->value('employee_master.department_master_pk');
        $otherDepartment = (int) DB::table('department_master')
            ->where('pk', '>', 0)->where('pk', '!=', $department)->orderBy('pk')->value('pk');

        $title = 'Read state probe ' . Str::random(8);
        $this->postStaffNotice([(string) $department], $title)->assertSessionHasNoErrors();
        $notice = DB::table('notices_notification')->where('notice_title', $title)->first();
        $this->assertNotNull($notice);

        $elsewhereTitle = 'Read state probe elsewhere ' . Str::random(8);
        $this->postStaffNotice([(string) $otherDepartment], $elsewhereTitle)->assertSessionHasNoErrors();
        $elsewhere = DB::table('notices_notification')->where('notice_title', $elsewhereTitle)->first();
        $this->assertNotNull($elsewhere);

        // Not an author: only markRead's exemption from the author-only middleware lets this login in.
        $this->as($recipient, [])->get(route('admin.notice.index'))->assertForbidden();

        $this->as($recipient, [])->postJson(route('admin.notice.read', $notice->pk))->assertOk();
        $this->as($recipient, [])->postJson(route('admin.notice.read', $notice->pk))->assertOk();
        $this->assertSame(1, DB::table('notice_reads')
            ->where('user_id', $recipient->pk)->where('notice_pk', $notice->pk)->count());

        // An id too long for an int is a 404 from the route, not a 500 from markRead(int $id).
        $this->as($recipient, [])->postJson('/admin/notice/99999999999999999999/read')->assertNotFound();

        // Same category, another department's notice: not in this login's feed.
        $this->as($recipient, [])->postJson(route('admin.notice.read', $elsewhere->pk))->assertNotFound();
        $this->assertFalse(DB::table('notice_reads')
            ->where('user_id', $recipient->pk)->where('notice_pk', $elsewhere->pk)->exists());

        $trainee = $this->officerTrainee();
        $this->as($trainee, ['Student-OT'])
            ->postJson(route('admin.notice.read', $notice->pk))
            ->assertNotFound();
        $this->assertFalse(DB::table('notice_reads')->where('user_id', $trainee->pk)->exists());
    }

    /**
     * An upload through store() lands on the public disk (client requirement) and
     * is still read only through the audience-gated route. Blocking the direct
     * /storage/notice_docs/ URL is web-server config: the test kernel never serves
     * /storage/ files, so a GET here would 404 with or without the block. It is
     * checked on the deployed server instead (deploy-notes-private-attachments.md,
     * "Verify", steps 1-5: notice-direct-access-check.sh before|after).
     */
    public function test_an_uploaded_notice_attachment_is_on_the_public_disk_and_served_only_to_its_audience(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $recipient = $this->employeeLogin();
        $department = (int) DB::table('employee_master')
            ->join('user_credentials', 'user_credentials.user_id', '=', 'employee_master.pk')
            ->where('user_credentials.pk', $recipient->pk)
            ->value('employee_master.department_master_pk');

        $title = 'Uploaded notice attachment ' . Str::random(8);
        $this->postStaffNotice([(string) $department], $title, UploadedFile::fake()->create('n.pdf', 10, 'application/pdf'))
            ->assertSessionHasNoErrors();
        $notice = DB::table('notices_notification')->where('notice_title', $title)->first();
        $this->assertNotNull($notice);

        $this->assertStringStartsWith('notice_docs/', (string) $notice->document);
        Storage::disk('public')->assertExists($notice->document);
        Storage::disk('private')->assertMissing($notice->document);

        Auth::logout();
        $this->get(route('admin.notice.attachment', $notice->pk))->assertRedirect();

        // The route streams the file itself; a redirect to /storage/... would only
        // work if the web server left that path open.
        $served = $this->as($recipient, [])->get(route('admin.notice.attachment', $notice->pk))->assertOk();
        $this->assertSame(Storage::disk('public')->get($notice->document), $served->streamedContent());
        // Opened inline in a browser tab, named after the notice.
        $this->assertSame('inline; filename=' . Str::slug($title) . '.pdf', $served->headers->get('Content-Disposition'));

        $this->as($this->officerTrainee(), ['Student-OT'])
            ->get(route('admin.notice.attachment', $notice->pk))
            ->assertNotFound();
    }

    public function test_replacing_or_deleting_a_notice_removes_its_old_attachment_file(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $department = (int) DB::table('department_master')->where('pk', '>', 0)->value('pk');
        $title = 'Attachment cleanup ' . Str::random(8);
        $this->postStaffNotice([(string) $department], $title, UploadedFile::fake()->create('old.pdf', 10, 'application/pdf'))
            ->assertSessionHasNoErrors();
        $notice = DB::table('notices_notification')->where('notice_title', $title)->first();
        $oldPath = $notice->document;
        Storage::disk('public')->assertExists($oldPath);

        $this->as($this->staffWithRole('Super Admin'), ['Super Admin'])
            ->put(route('admin.notice.update', Crypt::encrypt($notice->pk)), $this->staffNoticePayload(
                [(string) $department], $title, UploadedFile::fake()->create('new.pdf', 10, 'application/pdf')
            ))
            ->assertSessionHasNoErrors();

        $newPath = DB::table('notices_notification')->where('pk', $notice->pk)->value('document');
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertExists($newPath);
        Storage::disk('public')->assertMissing($oldPath);

        DB::table('notices_notification')->where('pk', $notice->pk)->update(['active_inactive' => 0]);
        $this->as($this->staffWithRole('Super Admin'), ['Super Admin'])
            ->delete(route('admin.notice.destroy', Crypt::encrypt($notice->pk)))
            ->assertSessionHas('success');

        Storage::disk('public')->assertMissing($newPath);
    }

    public function test_a_failed_audience_insert_leaves_no_notice_behind(): void
    {
        $failInserts = true;
        DB::connection()->beforeExecuting(function ($query) use (&$failInserts) {
            if ($failInserts && stripos($query, 'insert into `notice_audience_map`') === 0) {
                throw new \RuntimeException('simulated audience insert failure');
            }
        });

        $title = 'Atomic probe ' . Str::random(8);
        $department = (int) DB::table('department_master')->where('pk', '>', 0)->value('pk');

        $response = $this->postStaffNotice([(string) $department], $title);
        $failInserts = false;

        $this->assertSame(500, $response->getStatusCode(), 'the failure must surface, not be swallowed');
        $this->assertFalse(
            DB::table('notices_notification')->where('notice_title', $title)->exists(),
            'a notice whose audience could not be written must not be committed (it would read as "every department")'
        );
    }

    public function test_rolling_back_the_backfill_keeps_every_audience_row(): void
    {
        $migration = require base_path('database/migrations/2026_09_28_120000_backfill_notice_audience_map_scalars.php');

        DB::table('notice_audience_map')->insert([
            'notices_notification_pk' => (int) (DB::table('notices_notification')->value('pk') ?? 1),
            'audience_type' => 'C',
            'reference_pk' => 999999,
            'active_inactive' => 1,
        ]);
        $before = DB::table('notice_audience_map')->count();

        $migration->down();

        $this->assertSame($before, DB::table('notice_audience_map')->count(), 'down() must not delete form-written audience rows');
    }
}
