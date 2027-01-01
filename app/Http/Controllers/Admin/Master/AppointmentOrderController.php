<?php

namespace App\Http\Controllers\Admin\Master;

use App\Http\Controllers\Concerns\AuditsClubSocietyActions;
use App\Http\Controllers\Controller;
use App\Services\ClubSociety\AppointmentOrderService as Orders;
use App\Services\ClubSociety\ElectionSetupService as Setup;
use App\Services\NoticeBellNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Club and Society Result Drive -> Appointment Order (Club/ Society Election, Phase 3;
 * BRD Feature A; Figma 11 to 13): preview, draft letterhead, PDF and publish.
 *
 * Holders of `nomination_randomisation` can preview and download; saving the draft
 * and publishing are Super Admin only (route middleware). The rules live in
 * AppointmentOrderService.
 */
class AppointmentOrderController extends Controller
{
    use AuditsClubSocietyActions;

    public function show($course)
    {
        $coursePk = $this->courseOrFail($course);
        $order    = Orders::original($coursePk);
        $info     = Orders::course($coursePk);
        $published = ($order->status ?? null) === 'PUBLISHED';

        return view('admin.master.appointment_order.show', [
            'coursePk'  => $coursePk,
            'course'    => $info,
            'order'     => $order,
            'published' => $published,
            'blocking'  => $published ? [] : Orders::blocking($coursePk),
            'built'     => $published ? null : Orders::build($coursePk),
            'signer'    => $order ? Orders::signer($order) : null,
            'canEdit'   => (bool) isSidebarPrivilegedUser(),
            'changes'   => DB::table('office_bearer_change')->where('course_master_pk', $coursePk)->orderBy('changed_at')->get(),
        ]);
    }

    public function save(Request $request, $course)
    {
        $coursePk = $this->courseOrFail($course);
        $order = Orders::saveDraft($coursePk, $request->only(['order_no', 'order_date', 'signed_by', 'signer_designation', 'intro']), Auth::id());

        $this->auditClubSociety('appointment_order.draft_saved', [
            'order_pk' => (int) $order->pk, 'course_master_pk' => $coursePk, 'order_no' => $order->order_no,
        ]);

        return redirect()->route('master.election.draw.order.show', ['course' => $coursePk])->with('success', 'Order details saved.');
    }

    /** A-05: the PDF. A draft is generated now and marked DRAFT; a published order is the stored file. */
    public function pdf($course)
    {
        $coursePk = $this->courseOrFail($course);
        $order    = Orders::original($coursePk);
        if (! $order) {
            throw ValidationException::withMessages(['order' => 'Save the order details first.']);
        }

        $name = 'appointment-order-' . preg_replace('/[^A-Za-z0-9-]+/', '-', $order->order_no) . '.pdf';

        if ($order->status === 'PUBLISHED' && $order->pdf_path && Storage::disk(Orders::DISK)->exists($order->pdf_path)) {
            return Storage::disk(Orders::DISK)->download($order->pdf_path, $name, ['Content-Type' => 'application/pdf']);
        }

        return response(Orders::pdf($coursePk, $order), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $name . '"',
        ]);
    }

    public function publish($course)
    {
        $coursePk = $this->courseOrFail($course);
        $order    = Orders::publish($coursePk, Auth::id());
        \App\Services\ClubSociety\SocietyActivityService::syncOfficeBearerAccess();

        $this->auditClubSociety('appointment_order.published', [
            'order_pk' => (int) $order->pk, 'course_master_pk' => $coursePk,
            'order_no' => $order->order_no, 'notice_pk' => (int) $order->notice_pk,
        ]);

        // The circular's bell goes to every recipient after the response, as for any notice.
        $noticePk = (int) $order->notice_pk;
        $sender   = Auth::id();
        app()->terminating(function () use ($noticePk, $sender) {
            try {
                app(NoticeBellNotifier::class)->publish($noticePk, false, $sender);
            } catch (\Throwable $e) {
                report($e);
            }
        });

        return redirect()->route('master.election.draw.order.show', ['course' => $coursePk])
            ->with('success', 'Appointment order published and sent to All OTs and All LBSNAA through Sargam.');
    }

    private function courseOrFail($course): int
    {
        if (! is_scalar($course) || ! ctype_digit((string) $course) || ! Setup::rule((int) $course)) {
            throw ValidationException::withMessages(['course' => 'Choose a course with Election Rules.']);
        }

        return (int) $course;
    }
}
