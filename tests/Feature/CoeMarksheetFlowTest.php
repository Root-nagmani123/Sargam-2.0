<?php

namespace Tests\Feature;

use App\Models\COE\Marksheet;
use App\Models\COE\SignatureMaster;
use App\Models\User;
use App\Services\COE\MarksheetService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Concerns\SignsCoeMarksheets;
use Tests\TestCase;

/**
 * COE → Document Management: marksheets of the OTs ranked in Merit & Ranking are
 * Generated, Verify & Publish needs the UDC, AAO and COE signatures, and Verified
 * Marksheet lists what was published. Development database, in a transaction.
 */
class CoeMarksheetFlowTest extends TestCase
{
    use DatabaseTransactions;
    use SignsCoeMarksheets;

    private ?User $coe = null;

    private function admin(): User
    {
        return User::role('Super Admin')->first() ?? $this->markTestSkipped('Needs a Super Admin.');
    }

    /** A login with its own Active COE signature in Signature Master (Super Admin signs only when assigned, 2026-12-04). */
    private function coe(): User
    {
        return $this->coe ??= $this->signer('COE');
    }

    /** A Generated marksheet, as the listing has it; with $unsigned, one nobody has signed and that can be signed. */
    private function generated(bool $unsigned = false): array
    {
        if (! MarksheetService::enabled()) {
            $this->markTestSkipped('Needs the coe_marksheets table.');
        }
        if ($unsigned && ! MarksheetService::signingEnabled()) {
            $this->markTestSkipped('Needs the coe_marksheets signed column.');
        }
        foreach (['active', 'archived'] as $scope) {
            foreach (app(MarksheetService::class)->rows($scope) as $row) {
                if (! $row['published'] && (! $unsigned || empty($row['signatures']))) {
                    return $row;
                }
            }
        }
        $this->markTestSkipped('Needs an OT ranked in Merit & Ranking with a Pass / Fail'.($unsigned ? ', not signed yet.' : '.'));
    }

    /** Puts the UDC and AAO signatures on $row's marksheet, as if both had verified it, so the COE can publish. */
    private function verifiedByUdcAndAao(array $row): void
    {
        $pks = app(MarksheetService::class)->activeSignatures()
            ->mapWithKeys(fn ($s) => [MarksheetService::signatoryOf($s->designation_name) => $s->pk]);
        if (! isset($pks['UDC'], $pks['AAO'])) {
            $this->markTestSkipped('Needs an Active UDC and AAO signature.');
        }
        $at = now()->format('Y-m-d H:i:s');
        $record = Marksheet::where('examination_drive_id', (int) $row['sheet_key'])->where('student_master_pk', (int) $row['code'])->first();
        $record->signed = [
            'UDC' => ['signature' => (int) $pks['UDC'], 'by' => null, 'at' => $at],
            'AAO' => ['signature' => (int) $pks['AAO'], 'by' => null, 'at' => $at],
        ];
        $record->save();
    }

    public function test_the_screens_open(): void
    {
        $admin = $this->actingAs($this->admin());

        foreach (['admin.coe.marksheet-generation.index', 'admin.coe.verified-marksheet.index'] as $route) {
            $admin->get(route($route))->assertOk();
            $admin->get(route($route, ['scope' => 'archived']))->assertOk();
        }
        $admin->get(route('admin.coe.marksheet-generation.verify', ['sheet' => '1', 'ots' => ['1']]))->assertNotFound();
    }

    public function test_every_listed_marksheet_is_a_ranked_ot_with_a_result_and_a_number(): void
    {
        $row = $this->generated();

        $this->assertContains($row['result'], ['Pass', 'Fail']);
        $this->assertMatchesRegularExpression('#^MS/[A-Z0-9]+/\d{4}/\d{4}$#', $row['number']);
        $this->assertTrue(Marksheet::where('examination_drive_id', (int) $row['sheet_key'])
            ->where('student_master_pk', (int) $row['code'])->where('marksheet_number', $row['number'])->exists());

        $this->actingAs($this->admin())->get(route('admin.coe.marksheet-generation.index'))->assertOk();
        $page = $this->actingAs($this->admin())->get(route('admin.coe.marksheet.show', ['course' => $row['course_key'], 'ot' => $row['code']]))
            // The printed sheet carries a blank Remarks line, not the marksheet number (2026-11-19).
            ->assertOk()->assertSee($row['name'])->assertSee('Remarks')->assertDontSee($row['number']);
        // Nobody has signed it yet: no signatures on it.
        if (empty($row['signatures'])) {
            $page->assertDontSee('signature-master/', false);
        }
    }

    public function test_view_and_verify_shows_only_the_clicked_marksheet(): void
    {
        $row = $this->generated(true);
        $this->verifiedByUdcAndAao($row);

        $rows = $this->actingAs($this->coe())
            ->get(route('admin.coe.marksheet-generation.verify', ['sheet' => $row['sheet_key'], 'first' => $row['code']]))
            ->assertOk()->viewData('rows');

        // Only that OT's marksheet, never the drive's other OTs (tester 2026-12-03).
        $this->assertSame([$row['code']], array_column($rows, 'code'));
    }

    public function test_verify_document_downloads_and_prints_its_marksheets(): void
    {
        $row = $this->generated(true);
        $this->verifiedByUdcAndAao($row);
        $coe = $this->actingAs($this->coe());
        $sent = ['sheet' => $row['sheet_key'], 'ots' => [$row['code']]];

        // The page's Download menu and Print point at the server export, not the browser's print dialog (tester 2026-12-04).
        $coe->get(route('admin.coe.marksheet-generation.verify', ['sheet' => $row['sheet_key'], 'first' => $row['code']]))
            ->assertOk()->assertSee('marksheet-generation\/verify\/export\/__FORMAT__', false)
            ->assertSee('mvDownloadExcel', false)->assertDontSee('onclick="window.print()"', false);

        $csv = $coe->post(route('admin.coe.marksheet-generation.verify-export', ['format' => 'csv']), $sent)->assertOk()->streamedContent();
        $this->assertStringContainsString('VERIFY DOCUMENT', $csv);
        $this->assertStringContainsString('Total Records: 1', $csv);
        $this->assertStringContainsString($row['number'], $csv);

        $coe->post(route('admin.coe.marksheet-generation.verify-export', ['format' => 'excel']), $sent)->assertOk()->assertHeader('content-disposition');
        $coe->post(route('admin.coe.marksheet-generation.verify-export', ['format' => 'pdf']), $sent)->assertOk()->assertHeader('content-type', 'application/pdf');
        $coe->post(route('admin.coe.marksheet-generation.verify-export', ['format' => 'print']), $sent)->assertOk()->assertSee($row['number']);

        // Only marksheets the user may still sign come out, as on the page.
        $none = $coe->post(route('admin.coe.marksheet-generation.verify-export', ['format' => 'csv']), ['sheet' => $row['sheet_key'], 'ots' => ['999999999']])
            ->assertOk()->streamedContent();
        $this->assertStringNotContainsString('MS/', $none);
        $coe->post(route('admin.coe.marksheet-generation.verify-export', ['format' => 'csv']), ['sheet' => 'x', 'ots' => []])->assertSessionHasErrors(['sheet', 'ots']);
    }

    public function test_view_and_verify_selected_shows_only_the_ticked_marksheets_the_user_can_sign(): void
    {
        $row = $this->generated(true);
        $this->verifiedByUdcAndAao($row);
        // Another marksheet of the drive without the AAO's signature (or published) is not theirs to sign yet.
        $other = collect(app(MarksheetService::class)->sheetRows($row['sheet_key']))
            ->first(fn ($m) => $m['code'] !== $row['code'] && ($m['published'] || ! isset($m['signatures']['AAO'])));
        if ($other === null) {
            $this->markTestSkipped('Needs a second marksheet on the drive that the COE cannot sign yet.');
        }

        $rows = $this->actingAs($this->coe())
            ->get(route('admin.coe.marksheet-generation.verify', ['sheet' => $row['sheet_key'], 'ots' => [$row['code'], $other['code']]]))
            ->assertOk()->viewData('rows');

        $this->assertSame([$row['code']], array_column($rows, 'code'));
    }

    public function test_a_whole_course_is_opened_in_verify_document_by_post(): void
    {
        $row = $this->generated(true);
        $this->verifiedByUdcAndAao($row);
        $coe = $this->actingAs($this->coe());
        // 3000 OTs: too long for an address, and more fields than PHP's max_input_vars if sent one by one.
        $codes = implode(',', array_merge(range(900000001, 900002999), [$row['code']]));
        $sent = ['sheet' => $row['sheet_key'], 'codes' => $codes];

        $rows = $coe->post(route('admin.coe.marksheet-generation.verify-selected'), $sent)->assertOk()->viewData('rows');
        $this->assertSame([$row['code']], array_column($rows, 'code'));
        // Opening the page signs nothing.
        $this->assertArrayNotHasKey('COE', Marksheet::where('marksheet_number', $row['number'])->first()->signed);

        $csv = $coe->post(route('admin.coe.marksheet-generation.verify-export', ['format' => 'csv']), $sent)->assertOk()->streamedContent();
        $this->assertStringContainsString('Total Records: 1', $csv);
        $this->assertStringContainsString($row['number'], $csv);

        $coe->post(route('admin.coe.marksheet-generation.verify-selected'), ['sheet' => $row['sheet_key'], 'codes' => '999999999'])->assertNotFound();
        $coe->post(route('admin.coe.marksheet-generation.verify-selected'), ['sheet' => 'x', 'codes' => ''])->assertSessionHasErrors(['sheet', 'codes']);
        // The list page posts its ticked rows there.
        $coe->get(route('admin.coe.marksheet-generation.index'))->assertOk()->assertSee('name="codes"', false);
    }

    public function test_export_gives_the_rows_the_page_sent_in_every_format(): void
    {
        $row = $this->generated();
        $other = collect(app(MarksheetService::class)->rows('active'))->merge(app(MarksheetService::class)->rows('archived'))
            ->first(fn ($m) => $m['code'] !== $row['code'] || $m['sheet_key'] !== $row['sheet_key']);
        $admin = $this->actingAs($this->admin());
        $scope = collect(app(MarksheetService::class)->rows('archived'))->contains(fn ($m) => $m['number'] === $row['number']) ? ['scope' => 'archived'] : [];
        $key = $row['sheet_key'].'-'.$row['code'];

        // CSV: the Sargam band (title, filters), then only the row sent, with its columns.
        $csv = $admin->post(route('admin.coe.marksheet-generation.export', ['format' => 'csv', 'cols' => 'sno,name,number'] + $scope),
            ['keys' => $key, 'filters' => 'Course: Test'])->assertOk()->streamedContent();
        $this->assertStringContainsString('MARKSHEET GENERATION', $csv);
        $this->assertStringContainsString('Total Records: 1', $csv);
        $this->assertStringContainsString('Course: Test', $csv);
        $this->assertStringContainsString($row['number'], $csv);
        $this->assertStringNotContainsString('Roll Number', $csv);
        if ($other !== null && $other['number'] !== $row['number']) {
            $this->assertStringNotContainsString($other['number'], $csv);
        }

        // A key that is not on the user's list exports nothing.
        $none = $admin->post(route('admin.coe.marksheet-generation.export', ['format' => 'csv']), ['keys' => '999999-1'])
            ->assertOk()->streamedContent();
        $this->assertStringNotContainsString('MS/', $none);

        $admin->post(route('admin.coe.marksheet-generation.export', ['format' => 'excel'] + $scope), ['keys' => $key])->assertOk()
            ->assertHeader('content-disposition');
        $admin->post(route('admin.coe.marksheet-generation.export', ['format' => 'pdf'] + $scope), ['keys' => $key])->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $admin->post(route('admin.coe.verified-marksheet.export', ['format' => 'csv']), ['keys' => '-'])->assertOk();
        $admin->post(route('admin.coe.reexam-marksheet.export', ['format' => 'csv']), ['keys' => '-'])->assertOk();
        $admin->post(route('admin.coe.reexam-marksheet.verified-export', ['format' => 'csv']), ['keys' => '-'])->assertOk();
        $admin->post('/admin/coe/marksheet-generation/export/print', ['keys' => $key])->assertNotFound();

        // Each page points its Download menu at its own export.
        $admin->get(route('admin.coe.marksheet-generation.index'))->assertOk()->assertSee('marksheet-generation\/export\/__FORMAT__', false);
        $admin->get(route('admin.coe.verified-marksheet.index'))->assertOk()->assertSee('verified-marksheet\/export\/__FORMAT__', false);
        $admin->get(route('admin.coe.reexam-marksheet.index'))->assertOk()->assertSee('marksheet-generation\/reexam\/export\/__FORMAT__', false);
        $admin->get(route('admin.coe.reexam-marksheet.verified'))->assertOk()->assertSee('verified-marksheet\/reexam\/export\/__FORMAT__', false);
    }

    public function test_publish_is_validated(): void
    {
        $this->actingAs($this->admin())->postJson(route('admin.coe.marksheet-generation.publish'), ['sheet' => 'x', 'ots' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['sheet', 'ots']);
    }

    public function test_publish_is_refused_once_the_coes_own_signature_is_inactive(): void
    {
        $row = $this->generated(true);
        $this->verifiedByUdcAndAao($row);
        $coe = $this->coe();
        SignatureMaster::where('employee_master_pk', $coe->user_id)->update(['active_inactive' => 0]);

        $this->actingAs($coe)->postJson(route('admin.coe.marksheet-generation.publish'), ['sheet' => $row['sheet_key'], 'ots' => [$row['code']]])
            ->assertForbidden()->assertJsonPath('message', MarksheetService::NOT_ASSIGNED);

        $this->assertFalse(Marksheet::where('examination_drive_id', (int) $row['sheet_key'])
            ->where('student_master_pk', (int) $row['code'])->where('status', Marksheet::STATUS_PUBLISHED)->exists());
    }

    public function test_publish_saves_the_marksheet_and_lists_it_as_verified(): void
    {
        $row = $this->generated(true);
        $this->verifiedByUdcAndAao($row);

        $this->actingAs($this->coe())->postJson(route('admin.coe.marksheet-generation.publish'), ['sheet' => $row['sheet_key'], 'ots' => [$row['code']]])
            ->assertOk()->assertJsonPath('published', 1);

        $record = Marksheet::where('examination_drive_id', (int) $row['sheet_key'])->where('student_master_pk', (int) $row['code'])->first();
        $this->assertTrue($record->isPublished());
        $this->assertEquals($row['grand'], $record->snapshot['grand']);
        $this->assertEqualsCanonicalizing(['UDC', 'AAO', 'COE'], array_keys($record->snapshot['signatures']));

        // Published: signed.
        $this->actingAs($this->admin())->get(route('admin.coe.marksheet.show', ['sheet' => $row['sheet_key'], 'ot' => $row['code']]))
            ->assertOk()->assertSee('signature-master/', false);

        // Publishing again changes nothing.
        $this->actingAs($this->coe())->postJson(route('admin.coe.marksheet-generation.publish'), ['sheet' => $row['sheet_key'], 'ots' => [$row['code']]])
            ->assertOk()->assertJsonPath('published', 0);

        $scope = collect(app(MarksheetService::class)->rows('active'))->contains('number', $row['number']) ? [] : ['scope' => 'archived'];
        $this->actingAs($this->admin())->get(route('admin.coe.verified-marksheet.index', $scope))->assertOk()->assertSee($row['number']);
    }
}
