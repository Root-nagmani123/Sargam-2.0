<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ClubSociety\AppointmentOrderService as Orders;
use App\Services\ClubSociety\CarryForwardService as CarryForward;
use App\Services\ClubSociety\OfficeBearerChangeService as Changes;
use App\Services\ClubSociety\PhotoThumbnail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\PublishedElectionFixture;
use Tests\TestCase;

/**
 * The BRD items finished after Phase 5: the OT's read-only Office Bearers screen (§3),
 * the list export with photos and contacts (B-05), the email copy of a change (B-24),
 * the copied-course row of the Election Drives list (C-09) and listing thumbnails (NF-06).
 */
class OfficeBearerViewAndExportTest extends TestCase
{
    use PublishedElectionFixture;

    private const PHASE1 = 102;
    private const OTHER = 103;
    private const YASH = 3202;
    private const DEV = 3217;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootElection();
    }

    protected function tearDown(): void
    {
        $this->shutElection();
        parent::tearDown();
    }

    private function publish(): object
    {
        $this->drawHouses();
        $this->drawSocieties();
        $this->saveOrder();

        return Orders::publish(self::FC, 1);
    }

    private function actAsOt(int $studentPk): void
    {
        $user = (new User())->forceFill(['pk' => 9000 + $studentPk, 'user_id' => $studentPk, 'user_category' => 'S']);
        $this->actingAs($user)->withSession(['user_roles' => ['Student-OT']]);
    }

    public function test_an_ot_sees_the_list_of_their_course_read_only_with_the_published_order(): void
    {
        $order = $this->publish();
        $kj = $this->body('Kangchendjunga');
        $this->actAsOt(self::DEV);

        $this->get(route('club.society.office.bearers.index', ['body' => $kj->pk]))->assertOk()
            ->assertSee('Office Bearers – 101st FC')
            ->assertSee('View only')
            ->assertSee('Yash Thakur')
            ->assertSee('ot3202@example.test')
            ->assertSee(route('club.society.office.bearers.order.pdf', ['course' => self::FC, 'order' => $order->pk]), false)
            ->assertDontSee('Change History')
            ->assertDontSee(route('master.office.bearer.edit', ['assignment' => 1]), false)
            ->assertDontSee('Copy to Next Course');

        $this->get(route('club.society.office.bearers.order.pdf', ['course' => self::FC, 'order' => $order->pk]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('club.society.office.bearers.print', ['course' => self::FC]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Download: the same list as a PDF file or as Excel.
        $this->get(route('club.society.office.bearers.index', ['course' => self::FC]))
            ->assertSee(route('club.society.office.bearers.download', ['course' => self::FC, 'format' => 'xlsx']), false);
        $pdf = $this->get(route('club.society.office.bearers.download', ['course' => self::FC, 'format' => 'pdf']))->assertOk();
        $this->assertStringStartsWith('attachment', $pdf->headers->get('content-disposition'));
        $this->get(route('club.society.office.bearers.download', ['course' => self::FC, 'format' => 'xlsx']))->assertOk()->assertDownload();
        $this->get(route('club.society.office.bearers.download', ['course' => self::FC, 'format' => 'csv']))->assertNotFound();
    }

    public function test_l01_the_ots_own_house_opens_by_default(): void
    {
        $this->publish();
        $kj = $this->body('Kangchendjunga');
        $nd = $this->body('Nanda Devi');
        $this->assertNotSame($kj->pk, DB::table('election_body')->where('course_master_pk', self::FC)->orderBy('display_order')->orderBy('pk')->value('pk'));

        // Dev is in Kangchendjunga: that tab opens, not the first one.
        $this->actAsOt(self::DEV);
        $this->get(route('club.society.office.bearers.index'))->assertOk()
            ->assertSee('<h3 class="h6 fw-bold">Kangchendjunga</h3>', false);

        // A tab the OT picks still opens.
        $this->get(route('club.society.office.bearers.index', ['body' => $nd->pk]))->assertOk()
            ->assertSee('<h3 class="h6 fw-bold">Nanda Devi</h3>', false);

        // A body with no House Group is matched by name.
        DB::table('election_body')->where('pk', $kj->pk)->update(['house_group_pk' => null]);
        $this->get(route('club.society.office.bearers.index'))->assertOk()
            ->assertSee('<h3 class="h6 fw-bold">Kangchendjunga</h3>', false);
    }

    public function test_an_ot_cannot_open_another_course_and_a_non_ot_is_refused(): void
    {
        $order = $this->publish();
        DB::table('course_master')->insert(['pk' => self::OTHER, 'course_name' => 'Other Course', 'couse_short_name' => 'Other', 'start_year' => '2026-01-01']);
        DB::table('student_master')->insert(['pk' => 5001, 'first_name' => 'Outside', 'last_name' => 'Ot']);
        DB::table('student_master_course__map')->insert(['student_master_pk' => 5001, 'course_master_pk' => self::OTHER]);

        $this->actAsOt(5001);
        $this->get(route('club.society.office.bearers.index'))->assertOk()->assertSee('not published yet')->assertDontSee('Yash Thakur');
        $this->get(route('club.society.office.bearers.index', ['course' => self::FC]))->assertOk()->assertDontSee('Yash Thakur');
        $this->get(route('club.society.office.bearers.print', ['course' => self::FC]))->assertNotFound();
        $this->get(route('club.society.office.bearers.download', ['course' => self::FC, 'format' => 'xlsx']))->assertNotFound();
        $this->get(route('club.society.office.bearers.order.pdf', ['course' => self::FC, 'order' => $order->pk]))->assertNotFound();

        $staff = (new User())->forceFill(['pk' => 1, 'user_id' => 1, 'user_category' => 'E']);
        $this->actingAs($staff)->withSession(['user_roles' => ['Super Admin']]);
        $this->get(route('club.society.office.bearers.index'))->assertForbidden();
    }

    public function test_b05_the_list_downloads_and_prints_with_contacts(): void
    {
        $this->publish();
        $url = route('master.office.bearer.course', ['course' => self::FC]);
        $this->get($url)->assertOk()
            ->assertSee(route('master.office.bearer.list.export', ['course' => self::FC, 'format' => 'pdf']), false)
            ->assertSee(route('master.office.bearer.list.export', ['course' => self::FC, 'format' => 'print']), false);

        $pdf = $this->get(route('master.office.bearer.list.export', ['course' => self::FC, 'format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment;', $pdf->headers->get('Content-Disposition'));
        $print = $this->get(route('master.office.bearer.list.export', ['course' => self::FC, 'format' => 'print']))->assertOk();
        $this->assertStringContainsString('inline;', $print->headers->get('Content-Disposition'));
        $this->get(route('master.office.bearer.list.export', ['course' => self::FC, 'format' => 'xlsx']))->assertOk();
        $this->get(route('master.office.bearer.list.export', ['course' => self::FC, 'format' => 'csv']))->assertNotFound();

        $html = view('admin.master.office_bearer.list_pdf', [
            'course' => Orders::course(self::FC), 'bodies' => Changes::current(self::FC), 'order' => null, 'exportDate' => 'now',
        ])->render();
        $this->assertStringContainsString('Yash Thakur', $html);
        $this->assertStringContainsString('ot3202@example.test', $html);
        $this->assertStringContainsString('983202', $html);
        $this->assertStringContainsString('s600@example.test', $html);

        $rows = (new \App\Exports\OfficeBearerListExport(Changes::current(self::FC), Orders::course(self::FC)))->collection();
        $this->assertSame(87, $rows->count());
    }

    public function test_b24_a_change_is_emailed_as_well_as_rung(): void
    {
        $this->publish();
        DB::table('student_course_group_map')->where('student_master_pk', self::YASH)->update(['active_inactive' => 0]);
        $seat = (int) DB::table('office_bearer_assignment')->where('student_pk', self::YASH)->where('status', 'ACTIVE')->value('pk');
        $pks = Changes::apply($seat, ['action' => 'REPLACE', 'student' => self::DEV, 'reason' => 'LEFT', 'effective_date' => '2026-09-15', 'revised_order' => true], 1);

        config(['mail.from' => ['address' => 'sargam@example.test', 'name' => 'Sargam']]);
        Mail::purge();
        $transport = Mail::mailer()->getSymfonyTransport();
        Changes::notify($pks);
        $to = collect($transport->messages())->flatMap(fn ($m) => collect($m->getOriginalMessage()->getTo())->map(fn ($a) => $a->getAddress()))->all();
        $this->assertContains('ot3217@example.test', $to, 'the new office bearer');
        $this->assertContains('ot3202@example.test', $to, 'the one who left');
        $kj = $this->body('Kangchendjunga');
        $this->assertContains("s{$this->dn[$kj->pk]}@example.test", $to, 'the DN of the House');
        $this->assertSame(DB::table('notifications')->count(), count($to), 'one email per bell');
    }

    public function test_c09_a_copied_course_is_listed_with_election_drives(): void
    {
        $this->publish();
        DB::table('course_master')->insert(['pk' => self::PHASE1, 'course_name' => 'IAS Professional Course Phase I', 'couse_short_name' => 'IAS Phase I', 'start_year' => '2026-12-15']);
        foreach (DB::table('student_master')->pluck('pk') as $pk) {
            DB::table('student_master_course__map')->insert(['student_master_pk' => $pk, 'course_master_pk' => self::PHASE1]);
        }
        $this->assertSame([], CarryForward::copiedCourses()->all());

        CarryForward::copy(self::FC, self::PHASE1, ['ot' => '1', 'staff' => '1'], 1);
        $copied = CarryForward::copiedCourses();
        $this->assertSame([[self::PHASE1, 'IAS Phase I', '101st FC']], $copied->map(fn ($c) => [$c->coursePk, $c->course, $c->source])->all());
        $this->assertSame([], CarryForward::copiedCourses('archive')->all());

        // Figma 01 drives list: the FC is published, Phase I is copied with no schedule.
        $drives = \App\Services\ClubSociety\DrawService::drives()->keyBy('coursePk');
        $this->assertSame(['PUBLISHED', 'Published', 'Closed'], [$drives[self::FC]->state, $drives[self::FC]->label, $drives[self::FC]->schedule]);
        $this->assertSame(['COPIED', 'Copied from 101st FC', 'Not needed', null], [$drives[self::PHASE1]->state, $drives[self::PHASE1]->label, $drives[self::PHASE1]->schedule, $drives[self::PHASE1]->nominations]);
        $copiedList = route('master.office.bearer.course', ['course' => self::PHASE1]);
        $this->get(route('master.election.draw.index'))->assertOk()
            ->assertSee('Office Bearers – IAS Phase I')
            ->assertSee('Copied from 101st FC')
            ->assertSee('Not needed')
            ->assertSee($copiedList, false)
            ->assertSee(route('master.election.draw.order.show', ['course' => self::FC]), false);
        $this->get(route('master.election.draw.index', ['status' => 'archive']))->assertOk()->assertDontSee('IAS Phase I');

        // An OT of Phase I sees the copied list.
        $this->actAsOt(self::DEV);
        $this->get(route('club.society.office.bearers.index', ['course' => self::PHASE1]))->assertOk()
            ->assertSee('Office Bearers – IAS Phase I')->assertSee('Copied from 101st FC');
    }

    public function test_nf06_listing_photos_are_compressed_once_and_the_order_keeps_the_original(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD is not loaded on this PHP; listings serve the original photo');
        }

        $rel = 'nf06-test/' . uniqid() . '.png';
        $file = public_path('storage/' . $rel);
        @mkdir(dirname($file), 0777, true);
        $img = imagecreatetruecolor(1600, 2000);
        for ($i = 0; $i < 4000; $i++) {
            imagesetpixel($img, random_int(0, 1599), random_int(0, 1999), random_int(0, 0xFFFFFF));
        }
        imagepng($img, $file, 0);
        imagedestroy($img);
        $this->assertGreaterThan(PhotoThumbnail::MAX_BYTES, filesize($file));

        try {
            $thumb = PhotoThumbnail::ensure($rel);
            $this->assertNotNull($thumb);
            $this->assertLessThanOrEqual(PhotoThumbnail::MAX_BYTES, filesize(public_path('storage/' . $thumb)));
            $mtime = filemtime(public_path('storage/' . $thumb));
            $this->assertSame($thumb, PhotoThumbnail::ensure($rel), 'stored once');
            $this->assertSame($mtime, filemtime(public_path('storage/' . $thumb)));
            $this->assertStringEndsWith($thumb, PhotoThumbnail::url($rel));
            $this->assertStringEndsWith($thumb, \App\Services\ClubSociety\OfficeBearerService::photoUrl($rel));
        } finally {
            @unlink($file);
            isset($thumb) && $thumb && @unlink(public_path('storage/' . $thumb));
            @rmdir(dirname($file));
        }
    }
}
