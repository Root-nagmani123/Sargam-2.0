<?php

namespace App\Http\Controllers\Admin\Registration;

use App\Http\Controllers\Controller;
use App\Services\FC\StudentMasterSyncService;
use App\Support\FC\FcUploadUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * "Sync Student Master" — fills empty student_master columns of migrated FC trainees from their
 * FC registration forms. All rules live in StudentMasterSyncService; this is the screen.
 *
 * Gated by the same data_migration_students permission as Migrate FC Students (fc_route.php).
 */
class StudentMasterSyncController extends Controller
{
    public function __construct(private StudentMasterSyncService $sync) {}

    public function index(): View
    {
        return view('admin.registration.student_master_sync', [
            'courses' => DB::table('course_master')->where('active_inactive', 1)->orderBy('course_name')
                ->get(['pk', 'course_name', 'couse_short_name']),
            'services' => DB::table('service_master')->orderBy('service_name')
                ->get(['pk', 'service_name', 'service_short_name']),
            'groups' => StudentMasterSyncService::GROUPS,
        ]);
    }

    /** Every migrated trainee matching the filters, with what the sync would do. */
    public function data(Request $request): JsonResponse
    {
        $plans = $this->sync->plan($this->sync->loadRows($this->filters($request)), $this->groups($request));

        $rows = array_map(fn ($p) => [
            'pk' => $p['pk'],
            'login' => $p['login'],
            'name' => $p['name'],
            'course' => $p['course'],
            'service' => $p['service'],
            'status' => $p['status'],
            'reason' => $p['reason'],
            'fill_count' => $p['fill_count'],
            'fill_groups' => $p['fill_groups'],
            'photo' => $this->photoUrl($p),
        ], $plans);

        $counts = array_count_values(array_column($plans, 'status')) + ['needs' => 0, 'synced' => 0, 'blocked' => 0, 'no_form' => 0];

        return response()->json(['data' => $rows, 'counts' => $counts]);
    }

    /** Column-by-column plan for one trainee (the View modal). */
    public function detail(Request $request, int $pk): JsonResponse
    {
        $plans = $this->sync->plan($this->sync->loadRows(['pks' => [$pk]]), $this->groups($request));
        if ($plans === []) {
            abort(404);
        }
        $p = $plans[0];

        return response()->json([
            'pk' => $p['pk'],
            'login' => $p['login'],
            'name' => $p['name'],
            'status' => $p['status'],
            'reason' => $p['reason'],
            'photo_current' => filled($p['sm_photo']) ? build_student_photo_url($p['sm_photo']) : null,
            'photo_form' => filled($p['fc_photo']) ? FcUploadUrl::for($p['fc_photo'], FcUploadUrl::DEFAULT_PATH) : null,
            'groups' => StudentMasterSyncService::GROUPS,
            'changes' => array_map(fn ($c) => [
                'label' => $c['label'],
                'column' => $c['column'],
                'group' => $c['group'],
                'current' => $c['current'],
                'new' => $c['new'],
                'source' => $c['source'],
                'action' => $c['action'],
            ], $p['changes']),
        ]);
    }

    /** Totals per column for the selected trainees — shown before the admin confirms. */
    public function preview(Request $request): JsonResponse
    {
        $pks = $this->pks($request);
        $plans = $this->sync->plan($this->sync->loadRows(['pks' => $pks]), $this->groups($request));

        $columns = [];
        $students = 0;
        foreach ($plans as $p) {
            $students += $p['fill_count'] > 0 ? 1 : 0;
            foreach ($p['changes'] as $c) {
                if ($c['action'] === 'fill') {
                    $columns[$c['label']] = ($columns[$c['label']] ?? 0) + 1;
                }
            }
        }
        arsort($columns);

        return response()->json([
            'selected' => count($pks),
            'students' => $students,
            'fields' => array_sum($columns),
            'columns' => $columns,
            'blocked' => count(array_filter($plans, fn ($p) => in_array($p['status'], ['blocked', 'no_form'], true))),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'pks' => 'required|array|min:1|max:5000',
            'pks.*' => 'integer|min:1',
            'groups' => 'required|array|min:1',
            'groups.*' => 'string',
        ]);

        try {
            $summary = $this->sync->apply($this->pks($request), $this->groups($request), auth()->id(), 'page');
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json($summary);
    }

    public function runs(): JsonResponse
    {
        return response()->json(['data' => $this->sync->runs()->map(function ($r) {
            $groups = json_decode((string) $r->field_groups, true) ?: [];

            return [
                'id' => $r->id,
                'source' => $r->source,
                'groups' => array_values(array_intersect_key(StudentMasterSyncService::GROUPS, array_flip($groups))),
                'students_selected' => $r->students_selected,
                'students_updated' => $r->students_updated,
                'fields_filled' => $r->fields_filled,
                'photos_copied' => $r->photos_copied,
                'created_at' => $r->created_at,
                'actor' => $r->actor ?: ($r->source === 'command' ? 'command line' : '—'),
                'undone_at' => $r->undone_at,
                'undone_by' => $r->undone_by_name,
            ];
        })]);
    }

    public function undo(int $run): JsonResponse
    {
        try {
            return response()->json($this->sync->undo($run, auth()->id()));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }
    }

    // ------------------------------------------------------------------

    private function filters(Request $request): array
    {
        return [
            'course' => $request->input('course_filter'),
            'services' => (array) $request->input('filter_services', []),
            'search' => $request->input('filter_search'),
        ];
    }

    /** @return array<int, string> */
    private function groups(Request $request): array
    {
        $groups = $request->has('groups')
            ? (array) $request->input('groups', [])
            : array_keys(StudentMasterSyncService::GROUPS);

        return $this->sync->normaliseGroups($groups);
    }

    /** @return array<int, int> */
    private function pks(Request $request): array
    {
        return array_values(array_unique(array_filter(array_map('intval', (array) $request->input('pks', [])))));
    }

    private function photoUrl(array $p): ?string
    {
        if (filled($p['sm_photo'])) {
            return build_student_photo_url($p['sm_photo']);
        }
        if (filled($p['fc_photo'])) {
            return FcUploadUrl::for($p['fc_photo'], FcUploadUrl::DEFAULT_PATH);
        }

        return null;
    }
}
