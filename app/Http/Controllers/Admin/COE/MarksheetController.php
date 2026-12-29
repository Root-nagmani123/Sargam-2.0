<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Admin\COE\Concerns\CachesIndexPage;
use App\Http\Controllers\Concerns\ExportsMasterGrid;
use App\Http\Controllers\Controller;
use App\Services\COE\MarksheetDocument;
use App\Services\COE\MarksheetService;
use App\Services\COE\ReexamMarksheetService;
use App\Services\COE\ReexamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * COE → Document Management → Marksheet Generation / Verified Marksheet.
 *
 * Marksheets of the OTs ranked in Merit & Ranking, one per OT per examination drive
 * (a "sheet": the drive id, or "c<course>" for a legacy course-wise one); Verify &
 * Publish needs the UDC, AAO and COE signatures in Signature Master. Rules: MarksheetService.
 */
class MarksheetController extends Controller
{
    use CachesIndexPage;
    use ExportsMasterGrid;

    /** All a cached list row holds: what the lists show, never the marks. */
    public const LIST_KEYS = [
        'code', 'sheet_key', 'reexam_key', 'course_key', 'course', 'course_short', 'name', 'roll', 'service', 'batch',
        'examination', 'main_examination', 'exam_term', 'exam_type', 'subjects', 'result', 'number', 'generated_on',
        'published', 'status', 'state', 'signatures',
    ];

    /**
     * Only the lists (Marksheet Generation, Verified Marksheet, Re-exam tab) are cached in Redis
     * (CachesIndexPage, page `marksheet`). Verify, publish, view, PDF, exports and My Marksheet
     * always read the database, so a marksheet is never signed or printed from the cache.
     */
    public function __construct(private MarksheetService $marksheets)
    {
        $this->bumpIndexCacheOnWrite(['marksheet'], ['exportVerify', 'exportGeneration', 'exportVerified']);
    }

    /**
     * Tables the cached lists read: table => modified column, or [key column, modified column].
     * An edited student name shows within the TTL.
     */
    public static function listSources(): array
    {
        $sources = [
            'coe_evaluation_marks' => 'modified_date',
            'examination_drives' => ['id', 'modified_date'],
            'examination_drive_component_maps' => ['id', 'modified_date'],
            'examination_drive_faculty_maps' => ['id', 'modified_date'],
            'examination_type_master' => 'modified_date',
            'term_master' => 'modified_date',
            'subject_master' => 'modified_date',
            'component_master' => 'modified_date',
            'course_master' => 'modified_date',
            'service_master' => 'modified_date',
            'student_master' => null,
            'coe_roll_numbers' => 'modified_date',
            'coe_participant_codes' => 'modified_date',
        ];
        if (MarksheetService::enabled()) {
            $sources['coe_marksheets'] = 'modified_date';
        }
        if (ReexamService::enabled()) {
            $sources['coe_reexams'] = ['id', null];
            $sources['coe_reexam_candidates'] = ['id', null];
        }
        if (ReexamMarksheetService::enabled()) {
            $sources['coe_reexam_marksheets'] = 'modified_date';
        }

        return $sources;
    }

    /** Rows cut down to LIST_KEYS, for the cache. */
    public static function listOnly(array $rows): array
    {
        return array_map(fn (array $m) => array_intersect_key($m, array_flip(self::LIST_KEYS)), $rows);
    }

    public function generation(Request $request)
    {
        return $this->listing($request, 'admin.coe.marksheet.generation', fn ($m) => true);
    }

    public function verified(Request $request)
    {
        return $this->listing($request, 'admin.coe.marksheet.verified', fn ($m) => $m['published']);
    }

    /**
     * Verify Document. ?sheet=…&ots[]=… — the marksheets ticked (Verify, Verify Selected);
     * ?sheet=…&first=… — View & Verify: only the clicked OT's marksheet, if the user may still verify it
     * (was every marksheet of the drive, the clicked one first; tester 2026-12-03).
     */
    public function verify(Request $request)
    {
        $sheetKey = (string) $request->query('sheet');
        $rows = $this->verifyRows($request, $sheetKey, $request->filled('first') ? null : (array) $request->query('ots', []), (string) $request->query('first'));
        abort_if($rows === [], 404);

        return view('admin.coe.marksheet.verify', ['rows' => $rows, 'sheetKey' => $sheetKey]);
    }

    /**
     * Verify Document's Download (CSV / Excel / PDF) and Print, in the Sargam master format (POST
     * `sheet` + `ots[]`, the marksheets the page shows). Same rows as verify(): only those the user
     * may still sign (tester 2026-12-04: Download was the browser's print dialog, like Print).
     */
    public function exportVerify(Request $request, string $format)
    {
        $data = $request->validate([
            'sheet' => ['required', 'string', 'regex:/^c?\d+$/'],
            'ots' => ['required', 'array', 'min:1', 'max:5000'],
            'ots.*' => ['required', 'string', 'regex:/^\d+$/'],
        ]);
        $rows = collect($this->verifyRows($request, $data['sheet'], $data['ots']));
        $drives = $rows->pluck('examination')->filter(fn ($d) => $d && $d !== '-')->unique()->implode(', ');

        $columns = [
            'sno' => ['heading' => 'S. No.', 'width' => '5%', 'align' => 'center', 'value' => fn ($m, int $i) => $i + 1],
            'number' => ['heading' => 'Marksheet Number', 'width' => '17%', 'value' => fn ($m) => $m['number']],
            'name' => ['heading' => 'Participant Name', 'width' => '16%', 'value' => fn ($m) => $m['name']],
            'roll' => ['heading' => 'Roll Number', 'width' => '9%', 'value' => fn ($m) => $m['roll']],
            'course' => ['heading' => 'Course', 'width' => '25%', 'value' => fn ($m) => $m['course']],
            'drive' => ['heading' => 'Examination Drive', 'width' => '12%', 'value' => fn ($m) => $m['examination'] ?? '-'],
            'result' => ['heading' => 'Result', 'width' => '6%', 'align' => 'center', 'value' => fn ($m) => $m['result']],
            'generated' => ['heading' => 'Issue Date', 'width' => '10%', 'align' => 'center', 'value' => fn ($m) => $m['generated_on']],
        ];

        return $this->renderMasterExport(
            $format, $rows, $columns, 'Verify Document', 'VerifyDocument',
            $drives === '' ? '' : 'Examination Drive: '.$drives,
            'No marksheets to export', 'landscape'
        );
    }

    /**
     * Verify Document's marksheets of one sheet, only those the user may still sign:
     * `$ots` = the ticked ones; null = only `$first` (View & Verify).
     */
    private function verifyRows(Request $request, string $sheetKey, ?array $ots, string $first = ''): array
    {
        $rows = $this->withCanVerify($request, $this->marksheets->sheetRows($sheetKey));
        $codes = $ots === null ? [$first] : array_filter($ots, 'is_string');

        return array_values(array_filter($rows, fn ($m) => $m['can_verify'] && in_array($m['code'], $codes, true)));
    }

    /**
     * Verify (one, the ticked ones, or all on Verify Document). JSON. The UDC, AAO
     * or COE puts their signature on the marksheets; the COE's publishes them.
     */
    public function publish(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sheet' => ['required', 'string', 'regex:/^c?\d+$/'],
            'ots' => ['required', 'array', 'min:1'],
            'ots.*' => ['required', 'string', 'regex:/^\d+$/'],
        ]);

        $result = $this->marksheets->verify($request->user(), $data['sheet'], array_values(array_unique($data['ots'])));
        if ($result['error']) {
            return response()->json(['message' => $result['error']], $result['as'] === null ? 403 : 422);
        }

        $sheets = fn (int $n) => $n === 1 ? '1 marksheet' : "{$n} marksheets";

        return response()->json([
            'message' => match (true) {
                $result['published'] > 0 => $sheets($result['published']).' signed and published.',
                $result['signed'] > 0 => "Your {$result['as']} signature was added to ".$sheets($result['signed']).'. It is published once the COE verifies it.',
                $result['as'] === 'COE' => 'These marksheets were already published.',
                default => "You have already signed these marksheets as {$result['as']}.",
            },
            'signed' => $result['signed'],
            'published' => $result['published'],
        ]);
    }

    /** View Marksheet — ?verify=1 when opened from "View & Verify". */
    public function show(Request $request, string $sheet, string $ot)
    {
        $marksheet = $this->marksheets->find($sheet, $ot);
        abort_if($marksheet === null, 404);

        return view('admin.coe.marksheet.show', [
            'm' => $marksheet,
            'subjects' => $marksheet['subjects'],
            'signatories' => MarksheetService::SIGNATORIES,
            'signatures' => $this->marksheets->signaturesFor($marksheet),
            'verifying' => $request->boolean('verify'),
            'pdfUrl' => route('admin.coe.marksheet.download', ['sheet' => $sheet, 'ot' => $ot]),
        ]);
    }

    /** View Marksheet → Download: this marksheet as a PDF in its own LBSNAA layout (MarksheetDocument). */
    public function download(string $sheet, string $ot, MarksheetDocument $document)
    {
        $marksheet = $this->marksheets->find($sheet, $ot);
        abort_if($marksheet === null, 404);

        return $document->pdf($marksheet, $this->marksheets->signaturesFor($marksheet));
    }

    /**
     * Main and re-exam marksheets in one list (Figma). A re-exam marksheet (Pass / Fail only,
     * ReexamMarksheetService; `reexam_key` set, null on main rows) sits right after the OT's
     * marksheet of its main drive, else at the end; its tab follows its re-exam drive.
     * The Re-exam tab (ReexamMarksheetController) still lists them on their own.
     */
    private function listing(Request $request, string $view, callable $keep)
    {
        $scope = $request->query('scope') === 'archived' ? 'archived' : 'active';
        // Exams open by date, so today is part of the key; `can_verify` is per user and never cached.
        $data = $this->cachedIndexData('marksheet', ['list' => $view, 'scope' => $scope, 'today' => now()->toDateString()],
            self::listSources(), fn () => ['rows' => self::listOnly($this->mergedRows($scope, $keep))]);
        $rows = $this->withCanVerify($request, $data['rows']);

        return view($view, ['scope' => $scope, 'courses' => MarksheetService::courses($rows), 'rows' => $rows]);
    }

    /** CSV / Excel / PDF of Marksheet Generation in the Sargam master format (POST, see exportRows()). */
    public function exportGeneration(Request $request, string $format)
    {
        $scope = $request->query('scope') === 'archived' ? 'archived' : 'active';
        $rows = self::exportRows($request, $this->listRows($request, $scope, fn ($m) => true));

        $columns = [
            'sno' => ['heading' => 'S. No.', 'width' => '4%', 'align' => 'center', 'value' => fn ($m, int $i) => $i + 1],
            'name' => ['heading' => 'Participant', 'width' => '11%', 'value' => fn ($m) => $m['name'].($m['reexam_key'] ? ' (Re-exam)' : '')],
            'roll' => ['heading' => 'Roll Number', 'width' => '8%', 'value' => fn ($m) => $m['roll']],
            'course' => ['heading' => 'Course', 'width' => '14%', 'value' => fn ($m) => $m['course']],
            'drive' => ['heading' => 'Examination Drive', 'width' => '9%', 'value' => fn ($m) => $m['examination'] ?? '-'],
            'batch' => ['heading' => 'Batch / Phase', 'width' => '6%', 'value' => fn ($m) => $m['batch']],
            'term' => ['heading' => 'Examination Term', 'width' => '7%', 'value' => fn ($m) => $m['exam_term']],
            'type' => ['heading' => 'Examination Type', 'width' => '7%', 'value' => fn ($m) => $m['exam_type']],
            'result' => ['heading' => 'Result', 'width' => '5%', 'align' => 'center', 'value' => fn ($m) => $m['result']],
            'number' => ['heading' => 'Marksheet Number', 'width' => '14%', 'value' => fn ($m) => $m['number']],
            'generated' => ['heading' => 'Generated On', 'width' => '7%', 'align' => 'center', 'value' => fn ($m) => $m['generated_on']],
            'status' => ['heading' => 'Status', 'width' => '8%', 'align' => 'center', 'value' => fn ($m) => $m['status']],
        ];

        return $this->renderMasterExport(
            $format, $rows, $this->resolveExportColumns($request, $columns),
            'Marksheet Generation'.($scope === 'archived' ? ' - Archived' : ''), 'MarksheetGeneration',
            self::exportFilterLine($request, $scope === 'archived' ? 'Archived courses' : 'Active courses'),
            'No marksheets to export', 'landscape'
        );
    }

    /** CSV / Excel / PDF of Verified Marksheet (published only) in the Sargam master format. */
    public function exportVerified(Request $request, string $format)
    {
        $scope = $request->query('scope') === 'archived' ? 'archived' : 'active';
        $rows = self::exportRows($request, $this->listRows($request, $scope, fn ($m) => $m['published']));

        $columns = [
            'sno' => ['heading' => 'S. No.', 'width' => '5%', 'align' => 'center', 'value' => fn ($m, int $i) => $i + 1],
            'name' => ['heading' => 'Participant', 'width' => '16%', 'value' => fn ($m) => $m['name'].($m['reexam_key'] ? ' (Re-exam)' : '')],
            'roll' => ['heading' => 'Roll Number', 'width' => '10%', 'value' => fn ($m) => $m['roll']],
            'course' => ['heading' => 'Course', 'width' => '20%', 'value' => fn ($m) => $m['course']],
            'drive' => ['heading' => 'Examination', 'width' => '14%', 'value' => fn ($m) => $m['examination'] ?? '-'],
            'number' => ['heading' => 'Marksheet Number', 'width' => '17%', 'value' => fn ($m) => $m['number']],
            'generated' => ['heading' => 'Issue Date', 'width' => '9%', 'align' => 'center', 'value' => fn ($m) => $m['generated_on']],
            'status' => ['heading' => 'Document Status', 'width' => '9%', 'align' => 'center', 'value' => fn ($m) => 'Published'],
        ];

        return $this->renderMasterExport(
            $format, $rows, $this->resolveExportColumns($request, $columns),
            'Verified Marksheet'.($scope === 'archived' ? ' - Archived' : ''), 'VerifiedMarksheet',
            self::exportFilterLine($request, $scope === 'archived' ? 'Archived courses' : 'Active courses'),
            'No verified marksheets to export', 'landscape'
        );
    }

    /** A list row's key, as the page's `data-key`: "<sheet>-<ot>", a re-exam one "r<reexam>-<ot>". */
    public static function rowKey(array $m): string
    {
        return (! empty($m['reexam_key']) ? 'r'.$m['reexam_key'] : $m['sheet_key']).'-'.$m['code'];
    }

    /**
     * The rows an export covers: `keys` (POST, comma-separated row keys) are the rows the page
     * shows, in its order (filters, search, sort; only the ticked ones when any are). Only rows of
     * the user's own list can come out; no `keys` = the whole list.
     */
    public static function exportRows(Request $request, array $rows): \Illuminate\Support\Collection
    {
        $request->validate(['keys' => ['nullable', 'string', 'max:300000'], 'filters' => ['nullable', 'string', 'max:1000']]);
        $wanted = array_values(array_filter(explode(',', (string) $request->input('keys', ''))));
        if ($wanted === []) {
            return collect($rows);
        }
        $byKey = [];
        foreach ($rows as $m) {
            $byKey[self::rowKey($m)] = $m;
        }

        return collect($wanted)->unique()->map(fn ($k) => $byKey[$k] ?? null)->filter()->values();
    }

    /** The export's filter band: the scope, then the page's filters and search as it sent them. */
    public static function exportFilterLine(Request $request, string $scope): string
    {
        $sent = trim(preg_replace('/\s+/', ' ', (string) $request->input('filters', '')));

        return $scope.($sent === '' ? '' : '  |  '.$sent);
    }

    /** The listing's rows from the database (exports), each with `can_verify`. */
    private function listRows(Request $request, string $scope, callable $keep): array
    {
        return $this->withCanVerify($request, $this->mergedRows($scope, $keep));
    }

    /** Main and re-exam marksheets of $scope that $keep takes, a re-exam one right after its main one. */
    private function mergedRows(string $scope, callable $keep): array
    {
        $rows = array_map(fn ($m) => $m + ['reexam_key' => null], array_values(array_filter($this->marksheets->rows($scope), $keep)));
        foreach (array_filter(app(ReexamMarksheetService::class)->scopeRows($scope), $keep) as $rx) {
            $at = null;
            foreach ($rows as $i => $m) {
                if ($m['sheet_key'] === ($rx['sheet_key'] ?? null) && $m['code'] === $rx['code']) {
                    $at = $i;
                }
            }
            array_splice($rows, $at === null ? count($rows) : $at + 1, 0, [$rx]);
        }

        return $rows;
    }

    /**
     * `can_verify` on each row: the logged-in user has their own Active signature in
     * Signature Master (else never: only the person assigned there verifies, 2026-12-04),
     * not published, not signed yet by their designation (a UDC who verified it does not see Verify again), and
     * signed by the one before it (the AAO sees Verify only after the UDC, the COE
     * only after the AAO).
     */
    private function withCanVerify(Request $request, array $rows): array
    {
        $as = MarksheetService::signerRole($request->user());
        $before = $as === null ? null : MarksheetService::signsBefore($as);

        return array_map(fn ($m) => $m + [
            'can_verify' => ! $m['published'] && $as !== null && ! isset($m['signatures'][$as])
                && ($before === null || isset($m['signatures'][$before])),
        ], $rows);
    }
}
