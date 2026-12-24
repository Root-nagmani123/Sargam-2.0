<?php

namespace App\Http\Controllers\Admin\Master;

use App\Exports\ActivityParticipationExport;
use App\Exports\NominationSummaryExport;
use App\Http\Controllers\Concerns\AuditsClubSocietyActions;
use App\Http\Controllers\Controller;
use App\Services\ClubSociety\ActivityParticipationReport as Participation;
use App\Services\ClubSociety\AppointmentOrderService as Orders;
use App\Services\ClubSociety\ElectionSetupService as Setup;
use App\Services\ClubSociety\NominationReport as Report;
use App\Services\ClubSociety\SocietyActivityService as Activities;
use Illuminate\Support\Carbon;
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

    // ------------------------------------------------------------------ Feature M

    /** RP3: Activity Participation. */
    public function activity(Request $request)
    {
        $courses  = Report::courses();
        $coursePk = $this->pick($courses, $request->query('course'));
        $f        = $coursePk ? $this->activityFilters($request, $coursePk) : [];
        $report   = $coursePk ? Participation::summary($coursePk, $f) : null;

        $page = max(1, (int) $request->query('page', 1));
        $rows = $report ? new LengthAwarePaginator(
            $report->rows->forPage($page, Participation::PER_PAGE)->values(), $report->rows->count(), Participation::PER_PAGE, $page,
            ['path' => $request->url(), 'query' => $request->except('page')]
        ) : null;

        return view('admin.master.club_society_reports.activity', [
            'courses'   => $courses,
            'coursePk'  => $coursePk,
            'report'    => $report,
            'rows'      => $rows,
            'f'         => $f,
            'houses'    => $coursePk ? Setup::houseGroups($coursePk) : collect(),
            'societies' => $coursePk ? Activities::societies($coursePk) : collect(),
            'query'     => $this->activityQuery($coursePk, $f),
        ]);
    }

    /** RP4: the activities one OT took part in. */
    public function activityOt(Request $request, $student)
    {
        $coursePk = $this->pick(Report::courses(), $request->query('course'));
        abort_unless($coursePk && is_scalar($student) && ctype_digit((string) $student), 404);
        $f  = $this->activityFilters($request, $coursePk);
        $ot = Participation::forOt($coursePk, (int) $student, $f);
        abort_unless($ot && ($ot->stats->joined > 0 || $ot->house), 404);

        return view('admin.master.club_society_reports.activity_ot', [
            'coursePk'  => $coursePk,
            'course'    => Orders::course($coursePk),
            'ot'        => $ot,
            'f'         => $f,
            'houses'    => Setup::houseGroups($coursePk),
            'societies' => Activities::societies($coursePk),
            'back'      => route('master.club.society.reports.activity', array_filter(['course' => $coursePk] + $request->only(['house', 'body', 'from', 'to']))),
            'query'     => $this->activityQuery($coursePk, $f) + ['student' => (int) $student],
        ]);
    }

    /** M-06 / M-15: Excel or PDF of the table, or of one OT's list (?student=). */
    public function activityExport(Request $request, string $format)
    {
        abort_unless(in_array($format, ['xlsx', 'pdf'], true), 404);
        $coursePk = $this->pick(Report::courses(), $request->query('course'));
        abort_unless($coursePk, 404);
        $f       = $this->activityFilters($request, $coursePk);
        $course  = Orders::course($coursePk);
        $student = $request->filled('student') && ctype_digit((string) $request->query('student')) ? (int) $request->query('student') : null;

        if ($student) {
            $ot = Participation::forOt($coursePk, $student, $f);
            abort_unless($ot, 404);
            $title    = "{$ot->person->name} · Activities joined";
            $headings = ['S No.', 'Activity', 'Joined on', 'Date & time', 'Venue', 'Organised by', 'Organiser', 'Organising house', "OT's house", 'Joined', "Another house's activity"];
            $rows     = $ot->rows->values()->map(fn ($r, $i) => [$i + 1, $r->title, $r->joinedAt?->format('d/m/Y') ?? '', $r->start?->format('d/m/Y, h:i A') ?? '',
                $r->venue, $r->body, $r->organiser ? $r->organiser->name . ' (' . $r->organiser->position . ')' : '—', $r->orgHouse, $r->otHouse, $r->how, $r->other ? 'Yes' : 'No'])->all();
            $sub      = "{$ot->person->code} · {$ot->gender} · OT's house: " . ($ot->house ?? '—') . " · {$ot->stats->joined} joined, {$ot->stats->own} own house, {$ot->stats->other} other houses";
        } else {
            $report   = Participation::summary($coursePk, $f);
            $title    = 'Activity Participation';
            $headings = ['S No.', 'Officer Trainee', 'OT Code', 'Gender', "OT's house", 'Activities joined', "Own house's activities", "Other houses' activities", 'Other houses', 'Clubs / Societies'];
            $rows     = $report->rows->values()->map(fn ($r, $i) => [$i + 1, $r->name, $r->code, $r->gender, $r->house, $r->joined, $r->own, $r->other, $r->otherBy ?: '—', $r->bodies])->all();
            $c        = $report->cards;
            $sub      = "{$c->activities} activities completed · {$c->ots} of {$c->totalOts} OTs took part · {$c->participations} participations · {$c->other} in another house's activity ({$c->otherPct}%)";
        }

        $this->auditClubSociety('reports.activity_participation_exported', ['course_master_pk' => $coursePk, 'student_pk' => $student, 'format' => $format]);
        $name = preg_replace('/[^A-Za-z0-9_-]+/', '_', "{$title}_{$course->short}");

        if ($format === 'xlsx') {
            return Excel::download(new ActivityParticipationExport($title, $headings, $rows), $name . '.xlsx');
        }

        $html = view('admin.master.club_society_reports.activity_pdf', [
            'title' => $title, 'sub' => $sub, 'headings' => $headings, 'rows' => $rows, 'course' => $course,
            'filters' => $this->filterText($coursePk, $f), 'exportDate' => now()->format('d/m/Y, h:i A'),
        ])->render();

        return response(Orders::renderPdf($html, "{$title} – {$course->short}", false, 'L'), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $name . '.pdf"',
        ]);
    }

    /** @return array{house:?int, orgHouse:?int, body:?int, from:?Carbon, to:?Carbon, other:bool} */
    private function activityFilters(Request $request, int $coursePk): array
    {
        $houses = Setup::houseGroups($coursePk)->pluck('pk');
        $date   = function ($v) {
            if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                return null;
            }
            try {
                return Carbon::createFromFormat('Y-m-d', $v, 'Asia/Kolkata')->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        };

        return [
            'house'    => $this->optional($houses, $request->query('house')),
            'orgHouse' => $this->optional($houses, $request->query('org_house')),
            'body'     => $this->optional(Activities::societies($coursePk)->pluck('pk'), $request->query('body')),
            'from'     => $date($request->query('from')),
            'to'       => $date($request->query('to')),
            'other'    => $request->boolean('other'),
        ];
    }

    private function activityQuery(?int $coursePk, array $f): array
    {
        return array_filter([
            'course' => $coursePk, 'house' => $f['house'] ?? null, 'org_house' => $f['orgHouse'] ?? null, 'body' => $f['body'] ?? null,
            'from' => isset($f['from']) ? $f['from']->format('Y-m-d') : null, 'to' => isset($f['to']) ? $f['to']->format('Y-m-d') : null,
            'other' => ! empty($f['other']) ? 1 : null,
        ]);
    }

    private function filterText(int $coursePk, array $f): string
    {
        $houses = Setup::houseGroups($coursePk)->pluck('group_name', 'pk');
        $bodies = Activities::societies($coursePk)->pluck('name', 'pk');

        return implode(' · ', array_filter([
            $f['house'] ? "OT's house: " . $houses[$f['house']] : null,
            $f['orgHouse'] ? 'Organising house: ' . $houses[$f['orgHouse']] : null,
            $f['body'] ? 'Club / Society: ' . $bodies[$f['body']] : null,
            ($f['from'] || $f['to']) ? 'Period: ' . ($f['from']?->format('d/m/Y') ?? '…') . ' – ' . ($f['to']?->format('d/m/Y') ?? '…') : null,
            $f['other'] ? 'Only other houses' : null,
        ]));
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
