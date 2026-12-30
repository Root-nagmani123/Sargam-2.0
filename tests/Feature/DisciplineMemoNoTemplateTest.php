<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * PR #420 F-001: a Discipline Memo generated without a template showed one anyway.
 * memo_show() and exportPdfZip() fell back to MemoDiscipline::template(), a hasOne on
 * course_master_pk alone — the course's first Discipline Memo template of ANY
 * discipline — and update() substituted a default when the Edit modal posted none.
 * Decision 2026-12-18: a memo without a template shows no template body.
 */
class DisciplineMemoNoTemplateTest extends TestCase
{
    use RollsBackAgainstAppDatabase {
        setUp as openRollbackTransaction;
    }

    private int $coursePk;
    private int $studentPk;
    /** @var array<int,int> discipline pk => template pk */
    private array $templates = [];

    protected function setUp(): void
    {
        $this->openRollbackTransaction();

        // A course with no Discipline Memo template of its own, so every template the
        // course has is one this test created and can recognise.
        $this->coursePk = (int) DB::table('course_master')
            ->whereNotIn('pk', DB::table('memo_notice_templates')->whereNotNull('course_master_pk')
                ->where('memo_notice_type', 'Discipline Memo')->select('course_master_pk'))
            ->orderBy('pk')->value('pk');
        $this->studentPk = (int) DB::table('student_master')->orderBy('pk')->value('pk');
        $creator = DB::table('user_credentials')->orderBy('pk')->value('pk');
        if (! $this->coursePk || ! $this->studentPk || ! $creator) {
            $this->markTestSkipped('need a course without Discipline Memo templates, a student and a user');
        }

        // Two disciplines of the course, each with its own template (rolled back).
        foreach (['F001 Punctuality', 'F001 Dress Code'] as $i => $name) {
            $disciplinePk = DB::table('discipline_master')->insertGetId([
                'discipline_name' => $name,
                'mark_deduction' => 1,
                'course_master_pk' => $this->coursePk,
                'active_inactive' => 1,
            ], 'pk');
            $this->templates[$disciplinePk] = DB::table('memo_notice_templates')->insertGetId([
                'course_master_pk' => $this->coursePk,
                'discipline_master_pk' => $disciplinePk,
                'memo_notice_type' => 'Discipline Memo',
                'title' => "F001 template {$i}",
                'director_name' => "F001-DIRECTOR-{$i}",
                'director_designation' => 'Director',
                'content' => "<p>F001-TEMPLATE-BODY-{$i}</p>",
                'active_inactive' => 1,
                'created_by' => $creator,
            ], 'pk');
        }
    }

    private function admin()
    {
        return $this->as($this->staffWithRole('Super Admin'), ['Super Admin']);
    }

    private function disciplines(): array
    {
        return array_keys($this->templates);
    }

    /** Generate a memo through the real store with the template left blank. */
    private function generateWithoutTemplate(): int
    {
        $before = (int) DB::table('discipline_memo_status')->max('pk');

        $this->admin()->post(route('memo.discipline.discipline_generate_memo_store'), [
            'course_master_pk' => $this->coursePk,
            'discipline_master_pk' => $this->disciplines()[0],
            'memo_notice_template_pk' => '',
            'date_of_memo' => now()->toDateString(),
            'discipline_marks' => 1,
            'selected_student_list' => [$this->studentPk],
            'Remark' => 'F-001 probe',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $memo = DB::table('discipline_memo_status')->where('pk', '>', $before)
            ->where('student_master_pk', $this->studentPk)->first();
        $this->assertNotNull($memo, 'the memo was stored');
        $this->assertNull($memo->memo_notice_template_pk);
        $this->assertNull($memo->template_snapshot);

        return (int) $memo->pk;
    }

    private function assertNoTemplateBody(string $html): void
    {
        foreach ([0, 1] as $i) {
            $this->assertStringNotContainsString("F001-TEMPLATE-BODY-{$i}", $html);
            $this->assertStringNotContainsString("F001-DIRECTOR-{$i}", $html);
        }
    }

    public function test_memo_show_shows_no_template_body_for_a_memo_generated_without_one(): void
    {
        $pk = $this->generateWithoutTemplate();

        $response = $this->admin()->get(route('memo.discipline.memo.show', encrypt($pk)))->assertOk();

        $this->assertNull($response->viewData('template'));
        $this->assertNoTemplateBody($response->getContent());
        $response->assertSee('No template was selected for this memo.');
    }

    public function test_the_pdf_export_shows_no_template_body_for_a_memo_generated_without_one(): void
    {
        $pk = $this->generateWithoutTemplate();

        // The PDF's text is glyph-encoded, so check what the controller rendered it from.
        $rendered = [];
        View::composer('admin.memo_discipline.memo_show_pdf', function ($view) use (&$rendered) {
            $rendered[] = $view->getData();
        });

        $this->admin()->post(route('memo.discipline.export_pdf_zip'), ['ids' => [$pk]])
            ->assertOk()->assertHeader('Content-Type', 'application/zip');

        $this->assertCount(1, $rendered);
        $this->assertNull($rendered[0]['template']);
        $this->assertNoTemplateBody(view('admin.memo_discipline.memo_show_pdf', $rendered[0])->render());
    }

    public function test_saving_edit_without_a_template_keeps_it_empty(): void
    {
        $pk = $this->generateWithoutTemplate();
        $payload = [
            'date' => now()->toDateString(),
            'discipline_master_pk' => $this->disciplines()[1],
            'mark_deduction_submit' => 1,
            'minor_major' => 1,
            'remarks' => 'F-001 edit',
            'memo_notice_template_pk' => '',
        ];

        $this->admin()->post(route('memo.discipline.update', $pk), $payload)->assertOk()->assertJson(['success' => true]);
        $row = DB::table('discipline_memo_status')->where('pk', $pk)->first();
        $this->assertNull($row->memo_notice_template_pk, 'no template substituted on save');
        $this->assertNull($row->template_snapshot);

        // Control: a template that is picked is saved and frozen.
        $picked = $this->templates[$this->disciplines()[1]];
        $this->admin()->post(route('memo.discipline.update', $pk), ['memo_notice_template_pk' => $picked] + $payload)->assertOk();
        $row = DB::table('discipline_memo_status')->where('pk', $pk)->first();
        $this->assertSame($picked, (int) $row->memo_notice_template_pk);
        $this->assertStringContainsString('F001-TEMPLATE-BODY-1', (string) $row->template_snapshot);

        // ...and clearing it again empties both.
        $this->admin()->post(route('memo.discipline.update', $pk), $payload)->assertOk();
        $row = DB::table('discipline_memo_status')->where('pk', $pk)->first();
        $this->assertNull($row->memo_notice_template_pk);
        $this->assertNull($row->template_snapshot);
    }

    public function test_edit_returns_the_pinned_template_even_when_it_is_no_longer_offered(): void
    {
        $pk = $this->generateWithoutTemplate();
        $pinned = $this->templates[$this->disciplines()[0]];
        DB::table('discipline_memo_status')->where('pk', $pk)->update(['memo_notice_template_pk' => $pinned]);
        DB::table('memo_notice_templates')->where('pk', $pinned)->update(['active_inactive' => 0]);

        $this->admin()->get(route('memo.discipline.edit', $pk))->assertOk()
            ->assertJsonPath('memo_notice_template_pk', $pinned)
            ->assertJsonPath('current_template.pk', $pinned)
            ->assertJsonPath('current_template.content', '<p>F001-TEMPLATE-BODY-0</p>');

        // Unpinned: nothing to keep.
        DB::table('discipline_memo_status')->where('pk', $pk)->update(['memo_notice_template_pk' => null]);
        $this->admin()->get(route('memo.discipline.edit', $pk))->assertOk()->assertJsonPath('current_template', null);
    }

    public function test_the_backfill_pins_only_memos_created_before_the_template_became_optional(): void
    {
        $row = [
            'course_master_pk' => $this->coursePk,
            'discipline_master_pk' => $this->disciplines()[1],
            'student_master_pk' => $this->studentPk,
            'date' => '2026-11-01',
            'mark_deduction_submit' => 1,
            'minor_major' => 1,
        ];
        $legacy = DB::table('discipline_memo_status')->insertGetId($row + ['created_date' => '2026-11-01 10:00:00'], 'pk');
        $optional = DB::table('discipline_memo_status')->insertGetId($row + ['created_date' => now()], 'pk');
        $alreadyPinned = DB::table('discipline_memo_status')->insertGetId($row + [
            'created_date' => '2026-11-01 10:00:00',
            'memo_notice_template_pk' => $this->templates[$this->disciplines()[1]],
        ], 'pk');

        $migration = require base_path('database/migrations/2026_12_18_000000_backfill_legacy_discipline_memo_template_pin.php');
        $migration->up();

        $pin = fn (int $pk) => DB::table('discipline_memo_status')->where('pk', $pk)->value('memo_notice_template_pk');
        // What the removed course-level fallback showed: the course's lowest-pk template.
        $this->assertSame(min($this->templates), (int) $pin($legacy));
        $this->assertNull($pin($optional), 'a memo from after the change keeps "no template"');
        $this->assertSame($this->templates[$this->disciplines()[1]], (int) $pin($alreadyPinned), 'an existing pin is untouched');

        // The legacy memo still shows its template, now through the pin.
        $this->admin()->get(route('memo.discipline.memo.show', encrypt($legacy)))->assertOk()
            ->assertSee('F001-TEMPLATE-BODY-0', false);
    }
}
