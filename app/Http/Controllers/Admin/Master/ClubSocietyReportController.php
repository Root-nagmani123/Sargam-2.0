<?php

namespace App\Http\Controllers\Admin\Master;

use App\Exports\NominationSummaryExport;
use App\Http\Controllers\Concerns\AuditsClubSocietyActions;
use App\Http\Controllers\Controller;
use App\Services\ClubSociety\AppointmentOrderService as Orders;
use App\Services\ClubSociety\ElectionSetupService as Setup;
use App\Services\ClubSociety\NominationReport as Report;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Communications -> Club/ Society -> Reports (BRD Addendum v1.1 Feature H, Figma RP1 and
 * RP2): the Nomination Summary for a course and the list behind each of its numbers.
 * Super Admin only (route middleware). The counting is in NominationReport.
 */
class ClubSocietyReportController extends Controller
{
    use AuditsClubSocietyActions;

    public function index(Request $request)
    {
        $courses  = Report::courses();
        $coursePk = $this->pick($courses, $request->query('course'));

        return view('admin.master.club_society_reports.index', [
            'courses'  => $courses,
            'coursePk' => $coursePk,
            'report'   => $coursePk ? Report::summary($coursePk) : null,
        ]);
    }

    /** RP2: the nominations behind one number of the matrix. */
    public function nominations(Request $request)
    {
        [$coursePk, $housePk, $postPk] = $this->scope($request);
        $list = Report::list($coursePk, $housePk, $postPk);

        $page  = max(1, (int) $request->query('page', 1));
        $items = new LengthAwarePaginator(
            $list->items->forPage($page, Report::PER_PAGE)->values(),
            $list->items->count(),
            Report::PER_PAGE,
            $page,
            ['path' => $request->url(), 'query' => $request->except('page')]
        );

        return view('admin.master.club_society_reports.nominations', [
            'list'     => $list,
            'items'    => $items,
            'coursePk' => $coursePk,
            'housePk'  => $housePk,
            'postPk'   => $postPk,
        ]);
    }

    /**
     * H-08: Excel or PDF. With no House and no post it is the matrix (and, in Excel, every
     * nomination on a second sheet); otherwise the one list.
     */
    public function export(Request $request, string $format)
    {
        abort_unless(in_array($format, ['xlsx', 'pdf'], true), 404);
        [$coursePk, $housePk, $postPk] = $this->scope($request);
        $isList  = $request->boolean('list') || $housePk || $postPk;
        $summary = Report::summary($coursePk);
        $list    = Report::list($coursePk, $housePk, $postPk);
        $name    = Report::fileName($coursePk, $isList ? $list->title : '');

        $this->auditClubSociety('reports.nomination_summary_exported', [
            'course_master_pk' => $coursePk, 'house_group_pk' => $housePk, 'post_pk' => $postPk, 'format' => $format,
        ]);

        if ($format === 'xlsx') {
            return Excel::download(new NominationSummaryExport($isList ? null : $summary, $list), $name . '.xlsx');
        }

        $html = view('admin.master.club_society_reports.pdf', [
            'summary'    => $isList ? null : $summary,
            'list'       => $isList ? $list : null,
            'course'     => Orders::course($coursePk),
            'exportDate' => now()->format('d/m/Y, h:i A'),
        ])->render();

        return response(Orders::renderPdf($html, ($isList ? $list->title : 'Nomination Summary') . ' – ' . $summary->course, false, 'L'), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $name . '.pdf"',
        ]);
    }

    /** @return array{0:int, 1:?int, 2:?int} course, House and post, each checked against the course */
    private function scope(Request $request): array
    {
        $coursePk = $this->pick(Report::courses(), $request->query('course'));
        abort_unless($coursePk, 404, 'No course has Election Rules yet.');

        $housePk = $this->optional(Setup::houseGroups($coursePk)->pluck('pk'), $request->query('house'));
        $postPk  = $this->optional(Setup::posts($coursePk)->pluck('pk'), $request->query('post'));

        // A value that was given but is not of this course is an error, not "all".
        abort_if($request->filled('house') && ! $housePk, 404);
        abort_if($request->filled('post') && ! $postPk, 404);

        return [$coursePk, $housePk, $postPk];
    }

    private function pick($courses, $requested): ?int
    {
        $pks = $courses->pluck('pk');
        if (is_scalar($requested) && ctype_digit((string) $requested) && $pks->contains((int) $requested)) {
            return (int) $requested;
        }

        return $pks->first();
    }

    private function optional($allowed, $requested): ?int
    {
        $allowed = $allowed->map(fn ($p) => (int) $p);

        return is_scalar($requested) && ctype_digit((string) $requested) && $allowed->contains((int) $requested)
            ? (int) $requested
            : null;
    }
}
