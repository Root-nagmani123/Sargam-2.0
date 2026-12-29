<?php

namespace App\Http\Controllers\Admin\Master;

use App\Exports\OfficeBearerChangeExport;
use App\Exports\OfficeBearerListExport;
use App\Http\Controllers\Concerns\AuditsClubSocietyActions;
use App\Http\Controllers\Controller;
use App\Services\ClubSociety\AppointmentOrderService as Orders;
use App\Services\ClubSociety\CarryForwardService as CarryForward;
use App\Services\ClubSociety\ElectionSetupService as Setup;
use App\Services\ClubSociety\OfficeBearerChangeService as Changes;
use App\Services\NoticeBellNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Office Bearers of a course with a published appointment order (Club/ Society
 * Election, Phases 4 and 5; BRD Features B and C): the current list per body, Change
 * History, Update Office Bearer, Publish Revised Order and Copy to Next Course.
 *
 * Holders of `officer_bearers` see the list and the history read-only (B-02); the
 * edit form, saving a change and publishing a revised order are Super Admin only
 * (route middleware). History has no edit or delete route (B-23). The rules live in
 * OfficeBearerChangeService.
 */
class OfficeBearerChangeController extends Controller
{
    use AuditsClubSocietyActions;

    public function course(Request $request, $course)
    {
        $courses  = Changes::courses();
        $coursePk = $this->courseOrFail($course, $courses);
        $bodies   = Changes::current($coursePk);
        $bodyPk   = (int) $request->query('body');
        $body     = $bodies->firstWhere('pk', $bodyPk) ?? $bodies->first();
        $history  = Changes::history($coursePk);
        $base     = Changes::baseline($coursePk);
        $original = $base->order;
        $canEdit  = (bool) isSidebarPrivilegedUser();

        return view('admin.master.office_bearer.course', [
            'courses'   => $courses,
            'coursePk'  => $coursePk,
            'course'    => Orders::course($coursePk),
            'bodies'    => $bodies,
            'body'      => $body,
            'tab'       => $request->query('tab') === 'history' ? 'history' : 'current',
            'history'   => $history,
            'changes'   => $history->where('type', '!=', 'PUBLISH')->count(),
            'pending'   => $history->where('pending', true)->values(),
            'original'  => $original,
            'signer'    => $original ? Orders::signer($original) : null,
            'base'      => $base,
            // Phase 5 (C-01 to C-03): Copy to Next Course.
            'targets'   => $canEdit ? CarryForward::targets($coursePk) : collect(),
            'counts'    => $canEdit ? CarryForward::counts($coursePk) : null,
            'carryMode' => Setup::rule($coursePk)->carry_forward_mode ?? 'ASK',
            'corrigenda' => Changes::corrigenda($coursePk),
            'canEdit'   => $canEdit,
            'highlight' => (array) session('ob_changed', []),
        ]);
    }

    /** B-10 to B-16: Update Office Bearer. */
    public function edit($assignment)
    {
        $seat = Changes::seat($this->pk($assignment, 'assignment'));

        return view('admin.master.office_bearer.edit', [
            'seat'     => $seat,
            'course'   => Orders::course($seat->coursePk),
            'suggest'  => Changes::suggestions($seat),
            'manual'   => Changes::manualOptions($seat),
            'targets'  => Changes::swapTargets($seat),
            'reasons'  => Changes::REASONS,
            'actions'  => Changes::ACTIONS,
        ]);
    }

    /** B-17: save, then back to the list with the new rows highlighted. */
    public function update(Request $request, $assignment)
    {
        $assignmentPk = $this->pk($assignment, 'assignment');
        $data = $request->only(['action', 'student', 'employee', 'target', 'reason', 'effective_date', 'remarks', 'justification']);
        if (filled($request->input('manual_student'))) {
            $data['student'] = $request->input('manual_student');
        }
        $data['revised_order'] = $request->boolean('revised_order');

        $changePks = Changes::apply($assignmentPk, $data, Auth::id());
        \App\Services\ClubSociety\SocietyActivityService::syncOfficeBearerAccess();

        $rows = DB::table('office_bearer_change')->whereIn('pk', $changePks)->get();
        $first = $rows->first();
        $this->auditClubSociety('office_bearer.changed', [
            'course_master_pk' => (int) $first->course_master_pk,
            'change_type'      => $first->change_type,
            'change_pks'       => $changePks,
            'old_assignment_pks' => $rows->pluck('old_assignment_pk')->map(fn ($p) => (int) $p)->all(),
            'new_assignment_pks' => $rows->pluck('new_assignment_pk')->map(fn ($p) => (int) $p)->all(),
            'reason'           => $first->reason_code,
        ]);

        app()->terminating(fn () => Changes::notify($changePks));

        $bodyPk = DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->where('a.pk', $first->new_assignment_pk)->value('r.election_body_pk');
        $message = 'Change saved. The list is updated and the change is in Change History.';
        if ($first->in_revised_order) {
            $message .= ' Publish a revised order to issue it.';
        }

        return redirect()
            ->route('master.office.bearer.course', ['course' => (int) $first->course_master_pk, 'body' => (int) $bodyPk])
            ->with('success', $message)
            ->with('ob_changed', $rows->pluck('new_assignment_pk')->map(fn ($p) => (int) $p)->all());
    }

    /** B-20, B-21: Publish Revised Order. */
    public function publishRevised(Request $request, $course)
    {
        $coursePk = $this->courseOrFail($course, Changes::courses());
        $order = Changes::publishRevised($coursePk, $request->only(['order_date', 'signed_by', 'signer_designation']), Auth::id());
        \App\Services\ClubSociety\SocietyActivityService::syncOfficeBearerAccess();

        $this->auditClubSociety('appointment_order.corrigendum_published', [
            'order_pk' => (int) $order->pk, 'course_master_pk' => $coursePk,
            'order_no' => $order->order_no, 'notice_pk' => (int) $order->notice_pk,
        ]);

        $noticePk = (int) $order->notice_pk;
        $sender   = Auth::id();
        app()->terminating(function () use ($noticePk, $sender) {
            try {
                app(NoticeBellNotifier::class)->publish($noticePk, false, $sender);
            } catch (\Throwable $e) {
                report($e);
            }
        });

        return redirect()->route('master.office.bearer.course', ['course' => $coursePk, 'tab' => 'history'])
            ->with('success', "Revised order {$order->order_no} published and sent to All OTs and All LBSNAA through Sargam.");
    }

    /**
     * C-02, C-04, C-05: Copy to Next Course. "Run a new election drive" goes to Election
     * Rules for the target course (C-10); "Copy" shows the enrolment review. Nothing is
     * written here.
     */
    public function copyReview(Request $request, $course)
    {
        $coursePk = $this->courseOrFail($course, Changes::courses());
        $targetPk = $this->targetOrFail($coursePk, $request->query('to'));

        if ($request->query('method') === 'NEW_DRIVE') {
            return redirect()->route('master.election.rules.index', ['course' => $targetPk])
                ->with('success', 'Set up Election Rules and the nomination window for the new course to run its own election.');
        }

        $opts = ['ot' => $request->boolean('ot'), 'staff' => $request->boolean('staff')];
        $review = CarryForward::review($coursePk, $targetPk, $opts);
        $original = Orders::original($coursePk);

        return view('admin.master.office_bearer.copy_review', [
            'coursePk' => $coursePk,
            'review'   => $review,
            'publish'  => $request->boolean('publish'),
            'signerPk' => $original->signed_by_employee_pk ?? null,
            'signer'   => $original ? Orders::signer($original) : null,
        ]);
    }

    /** C-06 to C-08, C-11: write the copy and open the target's list. */
    public function copy(Request $request, $course)
    {
        $coursePk = $this->courseOrFail($course, Changes::courses());
        $targetPk = $this->targetOrFail($coursePk, $request->input('to'));

        $result = CarryForward::copy($coursePk, $targetPk, $request->only([
            'ot', 'staff', 'publish', 'choice', 'order_no', 'order_date', 'signed_by', 'signer_designation', 'intro',
        ]), Auth::id());
        \App\Services\ClubSociety\SocietyActivityService::syncOfficeBearerAccess();

        $this->auditClubSociety('office_bearer.copied', [
            'source_course_pk' => $coursePk, 'target_course_pk' => $targetPk,
            'copied' => $result->copied, 'vacant' => $result->vacant, 'change_pk' => $result->changePk,
            'order_pk' => $result->order ? (int) $result->order->pk : null,
            'created_rules' => $result->createdRules,
        ]);

        if ($result->order) {
            $noticePk = (int) $result->order->notice_pk;
            $sender   = Auth::id();
            app()->terminating(function () use ($noticePk, $sender) {
                try {
                    app(NoticeBellNotifier::class)->publish($noticePk, false, $sender);
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        }

        $message = "Copied {$result->copied} office bearers."
            . ($result->vacant ? " {$result->vacant} seats are vacant: use Fill Seat to fill them." : '')
            . ($result->order ? " Appointment order {$result->order->order_no} published." : '');

        return redirect()->route('master.office.bearer.course', ['course' => $targetPk])->with('success', $message);
    }

    /** A published order or corrigendum of the course, as stored. */
    public function orderPdf($course, $order)
    {
        $coursePk = $this->courseOrFail($course, Changes::courses());
        $row = DB::table('appointment_order')
            ->where('pk', $this->pk($order, 'order'))
            ->where('course_master_pk', $coursePk)
            ->where('status', 'PUBLISHED')
            ->first();
        if (! $row || ! $row->pdf_path || ! Storage::disk(Orders::DISK)->exists($row->pdf_path)) {
            abort(404);
        }

        $name = 'appointment-order-' . trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $row->order_no), '-') . '.pdf';

        return Storage::disk(Orders::DISK)->download($row->pdf_path, $name, ['Content-Type' => 'application/pdf']);
    }

    /** B-05: the current list with photos and contacts: pdf (download), print (inline PDF) or xlsx. */
    public function listExport($course, string $format)
    {
        $coursePk = $this->courseOrFail($course, Changes::courses());
        if (! in_array($format, ['pdf', 'print', 'xlsx'], true)) {
            abort(404);
        }
        $name = Changes::listFileName($coursePk);

        $this->auditClubSociety('office_bearer.list_exported', ['course_master_pk' => $coursePk, 'format' => $format]);

        if ($format === 'xlsx') {
            return Excel::download(new OfficeBearerListExport(Changes::current($coursePk), Orders::course($coursePk)), $name . '.xlsx');
        }

        return response(Changes::listPdf($coursePk), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => ($format === 'print' ? 'inline' : 'attachment') . '; filename="' . $name . '.pdf"',
        ]);
    }

    /** B-23: Change History as Excel or PDF. */
    public function historyExport($course, string $format)
    {
        $coursePk = $this->courseOrFail($course, Changes::courses());
        $info     = Orders::course($coursePk);
        $history  = Changes::history($coursePk);
        $base     = 'office-bearer-change-history-' . trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $info->short), '-');

        $this->auditClubSociety('office_bearer.history_exported', ['course_master_pk' => $coursePk, 'format' => $format]);

        if ($format === 'pdf') {
            $html = view('admin.master.office_bearer.history_pdf', [
                'course' => $info, 'history' => $history, 'exportDate' => now()->format('d/m/Y, h:i A'),
            ])->render();

            return response(Orders::renderPdf($html, "Change History – {$info->short}", false, 'L'), 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $base . '.pdf"',
            ]);
        }
        if ($format === 'xlsx') {
            return Excel::download(new OfficeBearerChangeExport($history, $info), $base . '.xlsx');
        }

        abort(404);
    }

    private function courseOrFail($course, $courses): int
    {
        if (! is_scalar($course) || ! ctype_digit((string) $course) || ! $courses->contains('pk', (int) $course)) {
            throw ValidationException::withMessages(['course' => 'Choose a course whose appointment order is published.']);
        }

        return (int) $course;
    }

    private function targetOrFail(int $coursePk, $to): int
    {
        if (! is_scalar($to) || ! ctype_digit((string) $to) || ! CarryForward::targets($coursePk)->contains('pk', (int) $to)) {
            throw ValidationException::withMessages(['to' => 'Choose a later course that has no office bearers yet and in which at least half of these OT office bearers are enrolled.']);
        }

        return (int) $to;
    }

    private function pk($value, string $field): int
    {
        if (! is_scalar($value) || ! ctype_digit((string) $value)) {
            throw ValidationException::withMessages([$field => 'Choose a row from the list.']);
        }

        return (int) $value;
    }
}
