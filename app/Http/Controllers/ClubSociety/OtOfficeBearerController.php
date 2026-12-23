<?php

namespace App\Http\Controllers\ClubSociety;

use App\Exports\OfficeBearerListExport;
use App\Http\Controllers\Controller;
use App\Services\ClubSociety\AppointmentOrderService as Orders;
use App\Services\ClubSociety\NominationService as Nominations;
use App\Services\ClubSociety\OfficeBearerChangeService as Changes;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * OT panel -> Club/ Society -> Office Bearers (BRD §3: "View Office Bearers list – OT Yes
 * (read-only)"; "View published order – Yes").
 *
 * The OT is taken from the session, never the request, and sees only the courses they
 * belong to (active enrolment or an active House) whose office bearers are live: a
 * published order or a copy from another course. There is no edit, copy or history here:
 * the change history carries reasons and remarks meant for administrators. The list, with
 * its contacts, can be printed or downloaded (PDF or Excel), as on every other list page.
 */
class OtOfficeBearerController extends Controller
{
    public function index(Request $request)
    {
        $courses  = $this->courses($this->studentPk());
        $coursePk = $this->chosen($courses, $request->query('course'));

        if ($coursePk === null) {
            return view('club_society.office_bearers.index', ['courses' => $courses, 'coursePk' => null]);
        }

        $bodies = Changes::current($coursePk);
        $bodyPk = (int) $request->query('body');
        $base   = Changes::baseline($coursePk);

        return view('club_society.office_bearers.index', [
            'courses'    => $courses,
            'coursePk'   => $coursePk,
            'course'     => Orders::course($coursePk),
            'bodies'     => $bodies,
            // L-01: the OT's own House opens unless they picked a tab.
            'body'       => $bodies->firstWhere('pk', $bodyPk) ?? $this->ownHouse($bodies, $coursePk) ?? $bodies->first(),
            'base'       => $base,
            'original'   => $base->order ?? null,
            'corrigenda' => Changes::corrigenda($coursePk),
        ]);
    }

    /** The same list as a file: PDF (with photos) or Excel. */
    public function download($course, string $format)
    {
        abort_unless(in_array($format, ['pdf', 'xlsx'], true), 404);
        $coursePk = $this->courseOrFail($course);
        $name     = Changes::listFileName($coursePk);

        if ($format === 'xlsx') {
            return Excel::download(new OfficeBearerListExport(Changes::current($coursePk), Orders::course($coursePk)), $name . '.xlsx');
        }

        return response(Changes::listPdf($coursePk), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $name . '.pdf"',
        ]);
    }

    /** B-05 for OTs: the current list with photos and contacts, as an inline PDF. */
    public function print($course)
    {
        $coursePk = $this->courseOrFail($course);

        return response(Changes::listPdf($coursePk), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . Changes::listFileName($coursePk) . '.pdf"',
        ]);
    }

    /** A published order (original or corrigendum) of one of the OT's courses. */
    public function orderPdf($course, $order)
    {
        $coursePk = $this->courseOrFail($course);
        $row = is_scalar($order) && ctype_digit((string) $order)
            ? DB::table('appointment_order')->where('pk', (int) $order)->where('course_master_pk', $coursePk)->where('status', 'PUBLISHED')->first()
            : null;
        if (! $row || ! $row->pdf_path || ! Storage::disk(Orders::DISK)->exists($row->pdf_path)) {
            abort(404);
        }

        $name = 'appointment-order-' . trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $row->order_no), '-') . '.pdf';

        return Storage::disk(Orders::DISK)->download($row->pdf_path, $name, ['Content-Type' => 'application/pdf']);
    }

    /** The OT's courses with live office bearers, newest first. */
    private function courses(int $studentPk): Collection
    {
        $mine = Nominations::coursesFor($studentPk)->pluck('course_master_pk');
        if (Schema::hasTable('student_master_course__map')) {
            $mine = $mine->merge(DB::table('student_master_course__map')
                ->where('student_master_pk', $studentPk)
                ->where('active_inactive', 1)
                ->pluck('course_master_pk'));
        }
        $mine = $mine->map(fn ($p) => (int) $p)->unique()->all();

        return Changes::courses()->filter(fn ($c) => in_array($c->pk, $mine, true))->values();
    }

    /** The tab of the OT's House in the course, by its House Group, else by name; null when none. */
    private function ownHouse(Collection $bodies, int $coursePk): ?object
    {
        $house = Nominations::coursesFor($this->studentPk())->firstWhere('course_master_pk', $coursePk);
        if (! $house) {
            return null;
        }
        $houses = $bodies->where('kind', 'HOUSE');
        $name   = fn (string $n) => preg_replace('/\s+house$/', '', strtolower(trim($n)));

        return $houses->firstWhere('house_group_pk', $house->house_group_pk)
            ?? $houses->first(fn ($b) => $name($b->name) === $name($house->house_name));
    }

    private function chosen(Collection $courses, $requested): ?int
    {
        if (is_scalar($requested) && ctype_digit((string) $requested) && $courses->contains('pk', (int) $requested)) {
            return (int) $requested;
        }

        return $courses->first()->pk ?? null;
    }

    private function courseOrFail($course): int
    {
        $pk = is_scalar($course) && ctype_digit((string) $course) ? (int) $course : 0;
        abort_unless($this->courses($this->studentPk())->contains('pk', $pk), 404);

        return $pk;
    }

    private function studentPk(): int
    {
        $pk = auth_student_master_pk();
        abort_if($pk === null || ! ctype_digit((string) $pk), 403, 'Office Bearers here are for Officer Trainees.');

        return (int) $pk;
    }
}
