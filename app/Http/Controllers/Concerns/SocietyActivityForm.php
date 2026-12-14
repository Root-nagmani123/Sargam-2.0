<?php

namespace App\Http\Controllers\Concerns;

use App\Services\ClubSociety\AppointmentOrderService;
use App\Services\ClubSociety\NominationService;
use App\Services\ClubSociety\SocietyActivityJoinService as Join;
use App\Services\ClubSociety\SocietyActivityService as Activities;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;

/**
 * The Society Activity form (BRD Addendum v1.1 E-12 to E-16, F-01, I-03 to I-06), shared by
 * the office bearer's Post/Edit Activity and the Super Admin's edit after the creator's
 * window (I-02).
 */
trait SocietyActivityForm
{
    /**
     * @param  object  $mine    body, name, course of the activity's body
     * @param  array   $routes  action, back, students, upload (URLs)
     */
    protected function activityForm(object $mine, ?object $a, int $creatorPk, array $routes, bool $admin = false, bool $coEditor = false)
    {
        $full = $a ? Activities::detail((int) $a->pk, true) : null;
        $participants = $full ? $full->participants : collect();

        return view('club_society.activities.form', [
            'mine'         => $mine,
            'activity'     => $a,
            'detail'       => $full,
            'admin'        => $admin,
            'coEditor'     => $coEditor,
            'routes'       => $routes,
            'courseName'   => AppointmentOrderService::course($mine->course)->short ?? '',
            'categories'   => Activities::CATEGORIES,
            'whoCanJoin'   => Activities::WHO_CAN_JOIN,
            'coOrganisers' => Activities::bodyOfficeBearers($mine->body)->reject(fn ($p) => $p->pk === $creatorPk)->values(),
            'chosenOrganisers' => $a ? DB::table('society_activity_organiser')->where('society_activity_pk', $a->pk)->pluck('student_pk')->map(fn ($p) => (int) $p)->all() : [],
            'participants' => $participants->where('source', 'ADDED_BY_CREATOR')->values(),
            'joined'       => $participants->whereIn('source', Join::JOINED)->values(),
            'onTheSpot'    => $participants->where('source', 'ON_THE_SPOT')->values(),
            'joinClosed'   => $a ? Activities::joinClosed($a) : false,
            'spotOpen'     => $a ? Activities::spotOpen($a) : false,
            'editUntil'    => $a ? Activities::editableUntil($a) : null,
            'approved'     => $a ? DB::table('society_activity_join_request')->where('society_activity_pk', $a->pk)->where('status', 'APPROVED')->count() : 0,
            'now'          => NominationService::now(),
            'maxPhotos'    => Activities::MAX_PHOTOS,
            'creatorHouse' => Activities::creatorHouse($creatorPk, $mine->course),
        ]);
    }

    protected function activityInput(Request $request, bool $publish): array
    {
        $need = $publish ? 'required' : 'nullable';

        $data = $request->validate([
            'title'                 => ['required', 'string', 'max:150'],
            'category'              => [$need, Rule::in(array_keys(Activities::CATEGORIES))],
            'date'                  => [$need, 'date_format:Y-m-d'],
            'start_time'            => [$need, 'date_format:H:i'],
            'end_time'              => [$need, 'date_format:H:i'],
            'venue'                 => [$need, 'string', 'max:255'],
            'description'           => [$need, 'string', 'max:5000'],
            'main_goal'             => [$need, 'string', 'max:5000'],
            'arrangements'          => [$need, 'string', 'max:5000'],
            'outcome_note'          => ['nullable', 'string', 'max:500'],
            'expected_participants' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'staff_volunteers'      => ['nullable', 'integer', 'min:0', 'max:1000'],
            'allow_join'            => ['nullable', 'boolean'],
            'auto_approve'          => ['nullable', 'boolean'],
            'max_participants'      => ['nullable', 'integer', 'min:1', 'max:5000'],
            'join_close_at'         => ['nullable', 'date_format:Y-m-d\TH:i'],
            'who_can_join'          => ['nullable', Rule::in(array_keys(Activities::WHO_CAN_JOIN))],
            'join_mode'             => ['nullable', Rule::in(['NONE', 'REQUEST', 'AUTO'])],
            'participants'          => ['nullable', 'array', 'max:2000'],
            'participants.*'        => ['integer'],
            'on_the_spot'           => ['nullable', 'array', 'max:500'],
            'on_the_spot.*'         => ['integer'],
            'co_organisers'         => ['nullable', 'array', 'max:50'],
            'co_organisers.*'       => ['integer'],
            'remove_photos'         => ['nullable', 'array'],
            'remove_photos.*'       => ['integer'],
            'photos'                => ['nullable', 'array', 'max:' . Activities::MAX_PHOTOS],
            'photos.*'              => ['file', 'image', 'mimes:jpg,jpeg,png', 'max:' . Activities::PHOTO_KB],
        ], [
            'photos.*.max'   => 'Each photo can be at most 5 MB.',
            'photos.*.mimes' => 'Photos must be JPG or PNG.',
            'photos.*.image' => 'Photos must be JPG or PNG.',
            'photos.max'     => 'An activity can have at most ' . Activities::MAX_PHOTOS . ' photos.',
        ]);

        // The form's single choice: no requests, Request to Join (approve each), or Join instantly.
        if (! empty($data['join_mode'])) {
            $data['allow_join']   = $data['join_mode'] !== 'NONE' ? 1 : 0;
            $data['auto_approve'] = $data['join_mode'] === 'AUTO' ? 1 : 0;
        }

        return $data;
    }

    /**
     * E-15: the format for "Upload a list (Excel)": a sheet with an OT Code column. The
     * upload reads OT codes from any cell, so a name column is ignored. No sample codes, so
     * an unedited file adds nobody.
     */
    public function uploadFormat()
    {
        return Excel::download(new class implements FromArray, WithHeadings, ShouldAutoSize {
            public function headings(): array
            {
                return ['OT Code', 'Name (optional)'];
            }

            public function array(): array
            {
                return [];
            }
        }, 'OT_list_format.xlsx');
    }

    /** E2 "Changes Saved": the OTs just added on the spot and the list's new size. */
    protected function spotFlash(object $saved): ?array
    {
        if (empty($saved->spotAdded)) {
            return null;
        }
        $names = NominationService::students($saved->spotAdded)->pluck('name')->values()->all();
        // As the Super Admin's list counts: organisers and participants, each once.
        $total = Activities::detail((int) $saved->pk, true)->participants->count();

        return ['names' => $names, 'total' => $total];
    }
}
