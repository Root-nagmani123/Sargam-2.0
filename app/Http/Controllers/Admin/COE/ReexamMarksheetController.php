<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Admin\COE\Concerns\CachesIndexPage;
use App\Http\Controllers\Concerns\ExportsMasterGrid;
use App\Http\Controllers\Controller;
use App\Services\COE\MarksheetService;
use App\Services\COE\ReexamMarksheetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * COE → Document Management → Marksheet Generation / Verified Marksheet → **Re-exam** tab.
 * Re-exam marksheets show only Pass / Fail; signed UDC → AAO → COE as the main marksheet.
 * Rules: ReexamMarksheetService. The main marksheet (MarksheetController) is unchanged.
 */
class ReexamMarksheetController extends Controller
{
    use CachesIndexPage;
    use ExportsMasterGrid;

    /** The list is cached as MarksheetController's (page `marksheet`); everything else reads the database. */
    public function __construct(private ReexamMarksheetService $marksheets)
    {
        $this->bumpIndexCacheOnWrite(['marksheet'], ['exportGeneration', 'exportVerified']);
    }

    public function generation(Request $request)
    {
        return $this->listing($request, false);
    }

    public function verified(Request $request)
    {
        return $this->listing($request, true);
    }

    /** Verify (one or the ticked ones of one re-exam). JSON. The COE's signature publishes. */
    public function publish(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reexam' => ['required', 'string', 'regex:/^\d+$/'],
            'ots' => ['required', 'array', 'min:1'],
            'ots.*' => ['required', 'string', 'regex:/^\d+$/'],
        ]);

        $result = $this->marksheets->verify($request->user(), $data['reexam'], array_values(array_unique($data['ots'])));
        if ($result['error']) {
            return response()->json(['message' => $result['error']], $result['as'] === null ? 403 : 422);
        }

        $sheets = fn (int $n) => $n === 1 ? '1 re-exam marksheet' : "{$n} re-exam marksheets";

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

    /** View Re-exam Marksheet — ?verify=1 shows Verify & Publish. */
    public function show(Request $request, string $reexam, string $ot)
    {
        $marksheet = $this->marksheets->find($reexam, $ot);
        abort_if($marksheet === null, 404);
        $marksheet = $this->withCanVerify($request, [$marksheet])[0];

        return view('admin.coe.marksheet.reexam_show', [
            'm' => $marksheet,
            'signatories' => MarksheetService::SIGNATORIES,
            'signatures' => app(MarksheetService::class)->signaturesFor($marksheet),
            'verifying' => $request->boolean('verify') && $marksheet['can_verify'],
        ]);
    }

    /** CSV / Excel / PDF of the Re-exam tab in the Sargam master format (POST; rows as MarksheetController::exportRows()). */
    public function exportGeneration(Request $request, string $format)
    {
        return $this->export($request, $format, false);
    }

    public function exportVerified(Request $request, string $format)
    {
        return $this->export($request, $format, true);
    }

    private function export(Request $request, string $format, bool $verifiedOnly)
    {
        $rows = MarksheetController::exportRows($request, $this->listRows($request, $verifiedOnly));
        $page = $verifiedOnly ? 'Verified Marksheet' : 'Marksheet Generation';

        $columns = [
            'sno' => ['heading' => 'S. No.', 'width' => '4%', 'align' => 'center', 'value' => fn ($m, int $i) => $i + 1],
            'name' => ['heading' => 'Participant', 'width' => '11%', 'value' => fn ($m) => $m['name']],
            'service' => ['heading' => 'Service', 'width' => '5%', 'value' => fn ($m) => $m['service'] ?? '-'],
            'roll' => ['heading' => 'Roll Number', 'width' => '8%', 'value' => fn ($m) => $m['roll']],
            'course' => ['heading' => 'Course', 'width' => '13%', 'value' => fn ($m) => $m['course']],
            'reexam' => ['heading' => 'Re-exam', 'width' => '13%', 'value' => fn ($m) => $m['examination'].' (of '.$m['main_examination'].')'],
            'subjects' => ['heading' => 'Re-exam Subjects', 'width' => '13%', 'value' => fn ($m) => collect($m['subjects'])
                ->map(fn ($s) => $s['name'].': '.$s['result'])->implode('; ')],
            'result' => ['heading' => 'Result', 'width' => '5%', 'align' => 'center', 'value' => fn ($m) => $m['result']],
            'number' => ['heading' => 'Marksheet Number', 'width' => '13%', 'value' => fn ($m) => $m['number']],
            'generated' => ['heading' => 'Generated On', 'width' => '7%', 'align' => 'center', 'value' => fn ($m) => $m['generated_on']],
            'status' => ['heading' => 'Status', 'width' => '8%', 'align' => 'center', 'value' => fn ($m) => $m['status']],
        ];

        return $this->renderMasterExport(
            $format, $rows, $this->resolveExportColumns($request, $columns),
            $page.' - Re-exam', $verifiedOnly ? 'VerifiedMarksheet_Reexam' : 'MarksheetGeneration_Reexam',
            MarksheetController::exportFilterLine($request, 'Re-exam marksheets'),
            'No re-exam marksheets to export', 'landscape'
        );
    }

    /** The tab's rows from the database (exports), each with `can_verify`. */
    private function listRows(Request $request, bool $verifiedOnly): array
    {
        return $this->withCanVerify($request, $this->tabRows($verifiedOnly));
    }

    /** The tab's rows (with `reexam_key`, so MarksheetController::rowKey() reads them). */
    private function tabRows(bool $verifiedOnly): array
    {
        return array_values(array_filter($this->marksheets->rows(), fn ($m) => ! $verifiedOnly || $m['published']));
    }

    private function listing(Request $request, bool $verifiedOnly)
    {
        $data = $this->cachedIndexData('marksheet', ['list' => 'reexam', 'verified' => $verifiedOnly, 'today' => now()->toDateString()],
            MarksheetController::listSources(), fn () => ['rows' => MarksheetController::listOnly($this->tabRows($verifiedOnly))]);
        $rows = $this->withCanVerify($request, $data['rows']);

        return view('admin.coe.marksheet.reexam_index', [
            'rows' => $rows,
            'verifiedOnly' => $verifiedOnly,
            'courses' => MarksheetService::courses($rows),
            'enabled' => ReexamMarksheetService::enabled(),
        ]);
    }

    /** As MarksheetController::withCanVerify: own signature in Signature Master, not published, not signed by this designation, signed by the one before. */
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
