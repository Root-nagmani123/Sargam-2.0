<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Controller;
use App\Services\COE\CourseParticipants;
use App\Services\COE\MarksheetService;
use App\Services\COE\ReexamMarksheetService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * COE → My Marksheet: an Officer Trainee's own **published** marksheets (main and re-exam),
 * with View / Download. The OT comes from the session (login category S, user_id =
 * student_master.pk), as on My Exam Seat; nothing in the address names the OT, so another
 * OT's marksheet cannot be opened. A marksheet not yet signed by the COE is not shown.
 * The bell "Marksheet Published" (MarksheetService::notifyPublished()) opens this page.
 */
class MyMarksheetController extends Controller
{
    // Resolved per request, not in the constructor: a route keeps its controller object, and
    // these services cache their rows, so a later request would see an earlier one's rows.
    private function marksheets(): MarksheetService
    {
        return app(MarksheetService::class);
    }

    private function reexams(): ReexamMarksheetService
    {
        return app(ReexamMarksheetService::class);
    }

    public function index()
    {
        $student = $this->student();
        if ($student === null) {
            return redirect()->route('admin.dashboard')->with('error', 'This page is only for Officer Trainees.');
        }
        $code = (string) $student->pk;
        $plain = fn ($v) => CourseParticipants::plainName((string) $v);
        $marksheets = $this->marksheets();

        $main = array_filter(array_merge($marksheets->rows('active'), $marksheets->rows('archived')),
            fn ($m) => $m['code'] === $code && $m['published']);
        $reexam = array_filter($this->reexams()->rows(), fn ($m) => $m['code'] === $code && $m['published']);

        $card = fn (array $m, bool $isReexam, string $url) => [
            'course' => $plain($m['course']),
            'examination' => $plain($m['examination'] ?? '-'),
            'reexam' => $isReexam,
            'number' => $m['number'],
            'result' => $m['result'],
            'issued' => $m['generated_on'],
            'url' => $url,
        ];
        $sheets = collect(array_map(fn ($m) => $card($m, false, route('admin.coe.my-marksheet.show', ['sheet' => $m['sheet_key']])), $main))
            ->merge(array_map(fn ($m) => $card($m, true, route('admin.coe.my-marksheet.reexam', ['reexam' => $m['reexam_key']])), $reexam))
            ->values();

        return view('admin.coe.marksheet.my', ['student' => $student, 'sheets' => $sheets]);
    }

    /** View / Download (?print=1) of the OT's own published marksheet of that drive (or legacy c<course>). */
    public function show(string $sheet)
    {
        $student = $this->student();
        abort_if($student === null, 403, 'This page is only for Officer Trainees.');
        $marksheets = $this->marksheets();
        $m = $marksheets->find($sheet, (string) $student->pk);
        abort_if($m === null || ! $m['published'], 404);

        return view('admin.coe.marksheet.show', [
            'm' => $m,
            'subjects' => $m['subjects'],
            'signatories' => MarksheetService::SIGNATORIES,
            'signatures' => $marksheets->signaturesFor($m),
            'verifying' => false,
        ]);
    }

    /** View / Download (?print=1) of the OT's own published re-exam marksheet. */
    public function showReexam(string $reexam)
    {
        $student = $this->student();
        abort_if($student === null, 403, 'This page is only for Officer Trainees.');
        $m = $this->reexams()->find($reexam, (string) $student->pk);
        abort_if($m === null || ! $m['published'], 404);

        return view('admin.coe.marksheet.reexam_show', [
            'm' => $m + ['can_verify' => false],
            'signatories' => MarksheetService::SIGNATORIES,
            'signatures' => $this->marksheets()->signaturesFor($m),
            'verifying' => false,
        ]);
    }

    /** The logged-in OT (student_master row), or null for anyone else. */
    private function student(): ?object
    {
        return DB::table('user_credentials as uc')
            ->join('student_master as sm', 'sm.pk', '=', 'uc.user_id')
            ->where('uc.pk', Auth::id())
            ->where('uc.user_category', 'S')
            ->first(['sm.pk', 'sm.display_name', 'sm.first_name', 'sm.middle_name', 'sm.last_name', 'sm.generated_OT_code']);
    }
}
