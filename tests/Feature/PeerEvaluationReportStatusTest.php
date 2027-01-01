<?php

namespace Tests\Feature;

use App\DataTables\PeerEvaluationReportDataTable;
use App\DataTables\PeerEventDataTable;
use App\DataTables\PeerReflectionFieldDataTable;
use App\Http\Controllers\Admin\PeerEvaluationReportController;
use App\Models\PeerEvent;
use App\Models\PeerGroupMember;
use App\Models\PeerReflectionField;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Evaluation Reports: the detail page's Status agrees with the grid's, and names
 * reach the grid escaped exactly once. Runs on the dev MySQL database in a transaction.
 */
class PeerEvaluationReportStatusTest extends TestCase
{
    use DatabaseTransactions;

    private const GROUP = 'A & B <b>x</b>';

    private array $members = [];

    protected function setUp(): void
    {
        parent::setUp();

        $admin = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'Super Admin')->value('model_id');
        $logins = DB::table('user_credentials')->where('user_category', 'S')->where('user_name', '<>', '')
            ->orderBy('pk')->limit(2)->get(['pk', 'user_name']);

        // A finished course: the grid lists no group without one.
        $course = DB::table('course_master')->where('end_date', '<', now()->toDateString())->value('pk');

        if (! $admin || ! $course || $logins->count() < 2) {
            $this->markTestSkipped('Needs a Super Admin, a finished course and two student logins.');
        }

        Auth::loginUsingId($admin);

        $groupId = DB::table('peer_groups')->insertGetId([
            'group_name' => self::GROUP, 'is_active' => 1, 'course_id' => $course,
        ]);
        $columnId = DB::table('peer_columns')->insertGetId(['column_name' => 'Teamwork', 'is_visible' => 1, 'group_id' => $groupId]);

        foreach ($logins as $login) {
            $this->members[] = DB::table('peer_group_members')->insertGetId([
                'group_id' => $groupId, 'member_pk' => 0, 'user_id' => $login->user_name, 'user_name' => $login->user_name,
            ]);
        }

        // The second member scores the first; the first has submitted nothing.
        DB::table('peer_scores')->insert([
            'member_id' => $this->members[0], 'column_id' => $columnId, 'group_id' => $groupId,
            'evaluator_id' => $logins[1]->pk, 'score' => 7,
        ]);
    }

    private function gridRow(int $memberId): array
    {
        $query = PeerEvaluationReportDataTable::baseQuery(new PeerGroupMember, ['status' => 'archive'])
            ->where('peer_group_members.id', $memberId);

        return app(PeerEvaluationReportDataTable::class)->dataTable($query)->make(true)->getData(true)['data'][0];
    }

    public function test_detail_status_is_the_ots_own_submission_as_in_the_grid(): void
    {
        $build = new ReflectionMethod(PeerEvaluationReportController::class, 'buildReport');
        $build->setAccessible(true);

        foreach ([[$this->members[0], false], [$this->members[1], true]] as [$memberId, $submitted]) {
            $report = $build->invoke(app(PeerEvaluationReportController::class), $memberId);

            $this->assertSame($submitted, $report['submitted']);
            $this->assertStringContainsString($submitted ? 'Submitted' : 'Pending', $this->gridRow($memberId)['status']);
        }
    }

    public function test_group_name_is_escaped_exactly_once(): void
    {
        $this->assertSame('A &amp; B &lt;b&gt;x&lt;/b&gt;', $this->gridRow($this->members[0])['group_name']);
    }

    public function test_events_and_reflection_fields_escape_names_exactly_once(): void
    {
        $course = DB::table('peer_groups')->where('group_name', self::GROUP)->value('course_id');
        DB::table('course_master')->where('pk', $course)->update(['course_name' => self::GROUP]);
        $event = DB::table('peer_events')->insertGetId(['event_name' => self::GROUP, 'course_id' => $course, 'is_active' => 1]);
        $field = DB::table('peer_reflection_fields')->insertGetId([
            'field_label' => self::GROUP, 'course_id' => $course, 'event_id' => $event, 'is_active' => 1,
        ]);

        $grids = [
            [PeerEventDataTable::class, PeerEventDataTable::baseQuery(new PeerEvent, status: 'archive')
                ->where('peer_events.id', $event), ['course_name', 'event_name']],
            [PeerReflectionFieldDataTable::class, PeerReflectionFieldDataTable::baseQuery(new PeerReflectionField, status: 'archive')
                ->where('peer_reflection_fields.id', $field), ['course_name', 'event_name', 'field_label']],
        ];

        foreach ($grids as [$grid, $query, $columns]) {
            $row = app($grid)->dataTable($query)->make(true)->getData(true)['data'][0];

            foreach ($columns as $column) {
                $this->assertSame('A &amp; B &lt;b&gt;x&lt;/b&gt;', $row[$column], "$grid $column");
            }
        }
    }
}
