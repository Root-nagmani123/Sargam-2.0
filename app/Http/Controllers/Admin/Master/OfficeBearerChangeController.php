<?php

namespace App\Http\Controllers\Admin\Master;

use App\Exports\OfficeBearerChangeExport;
use App\Http\Controllers\Concerns\AuditsClubSocietyActions;
use App\Http\Controllers\Controller;
use App\Services\ClubSociety\AppointmentOrderService as Orders;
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
 * Election, Phase 4; BRD Feature B): the current list per body, Change History,
 * Update Office Bearer and Publish Revised Order.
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
        $original = Orders::original($coursePk);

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
            'signer'    => Orders::signer($original),
            'corrigenda' => Changes::corrigenda($coursePk),
            'canEdit'   => (bool) isSidebarPrivilegedUser(),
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

    private function pk($value, string $field): int
    {
        if (! is_scalar($value) || ! ctype_digit((string) $value)) {
            throw ValidationException::withMessages([$field => 'Choose a row from the list.']);
        }

        return (int) $value;
    }
}
