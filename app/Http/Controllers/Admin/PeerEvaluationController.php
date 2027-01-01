<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use App\Imports\PeerGroupMembersImport;
use App\Exports\PeerEvaluationExport;
use PDF;
use Symfony\Component\HttpFoundation\StreamedResponse;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use App\Models\PeerGroup;
use App\Models\PeerEvent;
use App\Models\CourseMaster;
use App\Models\PeerColumn;
use App\Support\PeerEvaluationForm;
use App\Support\PeerReflectionType;
use App\Services\Peer\PeerEvaluationNotifier;

class PeerEvaluationController extends Controller
{
    /**
     * Display main management panel with Course → Event → Group hierarchy
     */
    public function index()
    {
        // Get courses with their events and group counts
		
		// Courses come from course_master now (peer_courses was retired by
		// 2026_08_24_000002_point_peer_evaluation_at_course_master). Only courses
		// that already carry peer content are listed - course_master has 145 rows
		// and paging through the ones with nothing attached is just noise. Use
		// "Manage Events" to attach an event to a new course.
		$courses = CourseMaster::query()
			->where(function ($query) {
				$query->whereExists(function ($sub) {
					$sub->selectRaw('1')->from('peer_events')
						->whereColumn('peer_events.course_id', 'course_master.pk');
				})->orWhereExists(function ($sub) {
					$sub->selectRaw('1')->from('peer_groups')
						->whereColumn('peer_groups.course_id', 'course_master.pk');
				});
			})
			->withCount([
				'peerEvents as events_count',
				'peerGroups as groups_count',
			])
			->with(['peerEvents' => function ($query) {
				$query->active()->withCount('groups');
			}])
			->orderBy('course_name')
			->paginate(5); 

        // Get groups with member count using proper Eloquent
        $groups = PeerGroup::with(['course', 'event'])
            ->withCount('members')
            ->where('is_active', 1)
            ->get();

        // Columns and reflection fields are NOT loaded here. This page manages
        // groups; PeerEvaluationColumnController and PeerReflectionFieldController
        // own those two, each on its own screen under Peer Evaluation, and the
        // duplicate editors that used to sit on this page have been removed.
        //
        // A flat $events list went out with them. The view never read it - the
        // per-course events it renders come off $courses->peerEvents - so it was
        // an extra query and a withCount on every page load for nothing.
        return view('admin.forms.peer_evaluation.admin', compact('courses', 'groups'));
    }

    // Course CRUD lived here. Courses are course_master rows now, owned by
    // Course Master (admin/programme) - this module no longer creates or
    // deletes them. See 2026_08_24_000002_point_peer_evaluation_at_course_master.

    // ==================== EVENT MANAGEMENT METHODS ====================

    /**
     * Add new event to course
     */
    public function addEvent(Request $request)
    {
        $request->validate([
            'event_name' => 'required|string|max:255',
            'course_id' => 'required|exists:course_master,pk'
        ]);

        try {
            PeerEvent::create([
                'event_name' => $request->event_name,
                'course_id' => $request->course_id,
                'is_active' => true
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Event added successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to add event: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get events by course (AJAX)
     */
    public function getEventsByCourse($courseId)
    {
        try {
            $events = PeerEvent::where('course_id', $courseId)->active()->get();
            return response()->json($events);
        } catch (\Exception $e) {
            return response()->json([]);
        }
    }

    // ==================== GROUP MANAGEMENT METHODS ====================

    /**
     * Add new group with course and event
     */
    public function addGroup(Request $request)
    {
        $request->validate([
            'group_name' => 'required|string|max:255',
            'course_id' => 'required|exists:course_master,pk',
            'event_id' => 'required|exists:peer_events,id',
            'max_marks' => 'required|numeric|min:1|max:100'
        ]);

        try {
            // Verify event belongs to course
            $event = PeerEvent::where('id', $request->event_id)
                ->where('course_id', $request->course_id)
                ->firstOrFail();

            PeerGroup::create([
                'group_name' => $request->group_name,
                'course_id' => $request->course_id,
                'event_id' => $request->event_id,
                'max_marks' => $request->max_marks,
                'is_active' => true,
                'is_form_active' => false
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Group added successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error adding group: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update max marks for group
     */
    public function updateMaxMarks(Request $request)
    {
        $request->validate([
            'group_id' => 'required|exists:peer_groups,id',
            'max_marks' => 'required|numeric|min:1|max:100'
        ]);

        try {
            $group = PeerGroup::findOrFail($request->group_id);
            $group->update([
                'max_marks' => $request->max_marks,
                'updated_at' => now()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Max marks updated successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update max marks: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Open or close one group's evaluation form.
     *
     * This is the admin's master switch over the OT-facing form: off, and nobody
     * in the group can fill or submit it, whatever criteria it carries. It is
     * driven from the group row on Manage Evaluation Columns and from the legacy
     * Manage Groups screen.
     */
    public function toggleFormStatus(Request $request, $id)
    {
        try {
            $group = PeerGroup::findOrFail($id);

            // The switch says which way it was moved, so honour that and only fall
            // back to flipping when a caller sends nothing. Two admins on the
            // screen at once - or one double click - then both settle on the state
            // the switch is actually showing, instead of on whichever request
            // happened to land second.
            $group->is_form_active = $request->has('is_form_active')
                ? $request->boolean('is_form_active')
                : ! $group->is_form_active;
            $group->save();

            // Both ways: switching the form ON is the moment the group's officer
            // trainees can fill it, and switching it OFF takes a form they were
            // told to fill away from them. The notifier re-checks the whole
            // open/closed rule and only tells people whose view of it changed, so
            // a group whose event has not started yet stays quiet here —
            // peer:notify-open-evaluations picks it up on the day it opens.
            app(PeerEvaluationNotifier::class)->announceGroup((int) $group->id);

            return response()->json([
                'status' => 'success',
                'is_form_active' => $group->is_form_active,
                'message' => $group->is_form_active
                    ? 'Evaluation form opened for ' . $group->group_name . '.'
                    : 'Evaluation form closed for ' . $group->group_name . '.',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete group
     */
    public function deleteGroup($id)
    {
        try {
            $group = PeerGroup::findOrFail($id);
            $group->delete();

            return response()->json([
                'success' => true,
                'message' => 'Group deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error deleting group: ' . $e->getMessage()
            ], 500);
        }
    }
    // ==================== EXISTING METHODS (Keep as is) ====================

    /**
     * Get members for a specific group (AJAX)
     */
    public function getGroupMembers($groupId)
    {
        // Names and logins of a group are for that group's own members only.
        if (! PeerEvaluationForm::membershipOf((int) $groupId, (int) auth()->user()->pk)) {
            return response()->json(['message' => 'You are not a member of this group.'], 403);
        }

        $members = DB::table('peer_group_members')
            ->where('group_id', $groupId)
            ->select('member_pk', 'user_name as first_name', 'user_id')
            ->get();

        return response()->json($members);
    }

    /**
     * Record one evaluator's submission for one group.
     *
     * Authorisation and validation both run off PeerEvaluationForm - the same
     * class user_index() renders from - so anything that could not be shown is
     * also refused here.
     *
     * The previous version trusted the request completely: any authenticated
     * caller could post any group_id with any member_id, any column_id and any
     * score, whether or not they were in the group and whether or not the form
     * was open.
     */
    public function store(Request $request)
    {
        $userPk = (int) auth()->user()->pk;

        $validated = $request->validate([
            'group_id' => ['required', 'integer'],
            'scores' => ['array'],
            'remarks' => ['array'],
            'remarks.*' => ['nullable', 'string', 'max:2000'],
            // Each answer is checked against its own field's rules further down.
            'reflections' => ['array'],
            'reflection_other' => ['array'],
        ]);

        $isDraft = $request->input('save_as') === 'draft';

        $group = DB::table('peer_groups')->where('id', $validated['group_id'])->first();

        if (! $group) {
            return back()->withInput()->with('error', 'That peer group no longer exists.');
        }

        // Membership, not role: holding an admin role does not put you in the
        // group, and peer_scores has nowhere to record a non-member.
        $membership = PeerEvaluationForm::membershipOf((int) $group->id, $userPk);

        if (! $membership) {
            return back()->withInput()->with('error', 'You are not a member of this group.');
        }

        if ($closed = PeerEvaluationForm::closedReason($group)) {
            return back()->withInput()->with('error', $closed);
        }

        // Resolved server-side. Ids in the request are only ever checked against
        // these, never trusted.
        $peers = PeerEvaluationForm::peersFor($group, (int) $membership->id)->keyBy('id');
        $peerIds = $peers->keys()->map(fn ($id) => (int) $id)->all();
        $columns = PeerEvaluationForm::columnsFor($group)->keyBy('id');
        $fields = PeerEvaluationForm::reflectionFieldsFor($group);

        if ($isDraft && PeerEvaluationForm::hasSubmitted((int) $group->id, $userPk)) {
            return back()->withInput()->with(
                'error',
                'You have already submitted this evaluation. Use Submit Evaluation to save your changes.'
            );
        }

        // The remarks box is offered when any criterion on the form asks for one:
        // the design puts one remark against the evaluated OT, not one per
        // criterion, so a single flag anywhere in scope opens it.
        $allowsRemarks = $columns->contains(fn ($column) => (bool) $column->has_remarks);

        $clean = [];
        // Distribute Marks given to each peer, summed across the criteria.
        $distributed = [];

        foreach ((array) $request->input('scores', []) as $memberId => $columnScores) {
            $memberId = (int) $memberId;

            if (! in_array($memberId, $peerIds, true)) {
                return back()->withInput()->with(
                    'error',
                    'That submission scored somebody who is not one of your peers in this group.'
                );
            }

            foreach ((array) $columnScores as $columnId => $score) {
                $column = $columns->get((int) $columnId);

                if (! $column) {
                    return back()->withInput()->with(
                        'error',
                        'That submission used a criterion that is not on this form.'
                    );
                }

                // An untouched box is not a zero - leave it unrecorded so the
                // report can tell "not scored" from "scored nothing".
                if ($score === null || $score === '') {
                    continue;
                }

                if (! is_numeric($score)) {
                    return back()->withInput()->with('error', 'Scores have to be numbers.');
                }

                $score = (float) $score;
                // Rate Peers caps on the column's own Max Marks; Distribute Marks
                // caps on the group's pool, the most one peer can receive. Same
                // rule - the same call - the form renders the box with.
                $max = PeerEvaluationForm::cellMax($column, $group);

                if ($score < 0 || $score > $max) {
                    return back()->withInput()->with('error', sprintf(
                        '%s has to be between 0 and %s.',
                        $column->column_name,
                        self::trimDecimals($max)
                    ));
                }

                if ($column->evaluation_type === PeerColumn::TYPE_DISTRIBUTE_MARKS) {
                    $distributed[$memberId] = ($distributed[$memberId] ?? 0) + $score;
                }

                $clean[$memberId][(int) $column->id] = $score;
            }
        }

        // buffer_marks is PER PEER: what one OT shares out between the group's
        // Distribute Marks criteria for one peer. cellMax() holds each box to it;
        // this stops one peer's boxes ADDING UP to more. It used to be one budget
        // across every peer, which a large group could not fill (100 marks over
        // 158 peers) - per peer, every peer can be scored whatever the group size.
        $buffer = PeerEvaluationForm::poolFor($group);

        foreach ($buffer > 0 ? $distributed : [] as $memberId => $given) {
            // Rounded to the 2dp scores are stored at, so 33.33 x 3 is not "over".
            if (round($given, 2) > $buffer) {
                return back()->withInput()->with('error', sprintf(
                    'Your Distribute Marks for %s add up to %s; the most one peer can get is %s.',
                    $peers->get($memberId)->first_name ?? 'a peer',
                    self::trimDecimals($given),
                    self::trimDecimals($buffer)
                ));
            }
        }

        // Every question on the form, not only the posted ones: an unticked
        // checkbox group posts nothing, and a required one may not be skipped.
        $reflections = [];

        foreach ($fields as $field) {
            $raw = $request->input('reflections.' . $field->id);

            try {
                $reflections[(int) $field->id] = PeerReflectionType::answer(
                    $field,
                    $raw,
                    $request->input('reflection_other.' . $field->id),
                    ! $isDraft
                );
            } catch (\InvalidArgumentException $e) {
                return back()->withInput()->with('error', $e->getMessage());
            }
        }

        if ($isDraft) {
            return $this->saveDraft($request, $group, $userPk, $peerIds, $clean, $allowsRemarks, $reflections);
        }

        try {
            DB::beginTransaction();

            foreach ($clean as $memberId => $columnScores) {
                foreach ($columnScores as $columnId => $score) {
                    DB::table('peer_scores')->updateOrInsert(
                        [
                            'member_id' => $memberId,
                            'column_id' => $columnId,
                            'group_id' => $group->id,
                            'evaluator_id' => $userPk,
                        ],
                        [
                            'score' => $score,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]
                    );
                }
            }

            if ($allowsRemarks) {
                // One free-text note per evaluated OT, keyed the same way the
                // scores are so the Evaluation Report can line a remark up with
                // that evaluator's scores. A cleared box deletes the row rather
                // than storing an empty one.
                foreach ((array) $request->input('remarks', []) as $memberId => $remark) {
                    $memberId = (int) $memberId;

                    if (! in_array($memberId, $peerIds, true)) {
                        continue;
                    }

                    $remark = is_string($remark) ? trim($remark) : '';

                    if ($remark === '') {
                        DB::table('peer_evaluation_remarks')
                            ->where([
                                'member_id' => $memberId,
                                'group_id' => $group->id,
                                'evaluator_id' => $userPk,
                            ])
                            ->delete();
                        continue;
                    }

                    DB::table('peer_evaluation_remarks')->updateOrInsert(
                        [
                            'member_id' => $memberId,
                            'group_id' => $group->id,
                            'evaluator_id' => $userPk,
                        ],
                        [
                            'remarks' => mb_substr($remark, 0, 2000),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]
                    );
                }
            }

            foreach ($reflections as $fieldId => $description) {
                if ($description === '') {
                    DB::table('reflection_responses')
                        ->where([
                            'evaluator_id' => $userPk,
                            'field_id' => $fieldId,
                            'group_id' => $group->id,
                        ])
                        ->delete();
                    continue;
                }

                DB::table('reflection_responses')->updateOrInsert(
                    [
                        'evaluator_id' => $userPk,
                        'field_id' => $fieldId,
                        'group_id' => $group->id,
                    ],
                    [
                        'description' => $description,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }

            DB::table('peer_evaluation_drafts')
                ->where('group_id', $group->id)
                ->where('evaluator_id', $userPk)
                ->delete();

            DB::commit();

            return redirect()->route('peer.index', ['group_id' => $group->id])
                ->with('success', 'Evaluation submitted successfully!');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Failed to store evaluation: ' . $e->getMessage());

            return back()->withInput()->with('error', 'Failed to submit evaluation. Please try again.');
        }
    }

    /** Park an unfinished form. Nothing here reaches a report until it is submitted. */
    private function saveDraft(
        Request $request,
        object $group,
        int $userPk,
        array $peerIds,
        array $scores,
        bool $allowsRemarks,
        array $reflections
    ) {
        $remarks = $allowsRemarks
            ? array_filter(array_intersect_key((array) $request->input('remarks', []), array_flip($peerIds)), 'filled')
            : [];

        DB::table('peer_evaluation_drafts')->upsert([[
            'group_id' => $group->id,
            'evaluator_id' => $userPk,
            'payload' => json_encode([
                'scores' => $scores,
                'remarks' => $remarks,
                'reflections' => array_filter($reflections, 'filled'),
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['group_id', 'evaluator_id'], ['payload', 'updated_at']);

        return redirect()->route('peer.index', ['group_id' => $group->id])
            ->with('success', 'Draft saved. It is not submitted yet - come back and submit before the window closes.');
    }

    /**
     * Reflection answers as last typed, when store() sent the form back.
     *
     * @return array<int, string>
     */
    private function oldReflections(Request $request, $fields): array
    {
        $typed = (array) $request->old('reflections', []);
        $answers = [];

        foreach ($fields as $field) {
            $raw = $typed[$field->id] ?? null;

            try {
                $answers[$field->id] = PeerReflectionType::answer($field, $raw, $request->old('reflection_other.' . $field->id), false);
            } catch (\InvalidArgumentException $e) {
                // Over the limit: give the text back so it can be shortened.
                $answers[$field->id] = is_string($raw) ? $raw : '';
            }
        }

        return $answers;
    }

    /** "10.00" -> "10", "7.50" -> "7.5". Marks are decimals but read as counts. */
    private static function trimDecimals(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    /**
     * The OT-facing evaluation form.
     *
     * Every decision about what appears here - which groups, which criteria,
     * which peers, whether the form is open at all - comes from
     * App\Support\PeerEvaluationForm, and store() validates against the same
     * class. They used to run separate queries, which is how a column belonging
     * to another course could be rendered, and how any column_id in the table
     * could be posted back.
     *
     * A locked evaluation gets NO FORM - closedReason() explains why, and the
     * page offers the OT's own report instead. The greyed-out grid this used to
     * render still read as a form: criteria, peers, reflection questions and a
     * Submit button, all dead, and nothing but the colour saying so.
     */
    public function user_index(Request $request)
    {
        $userPk = (int) auth()->user()->pk;

        // Only groups this OT is actually a member of. Membership is resolved
        // through the login handle, not by comparing ids - see
        // PeerEvaluationForm's identity note.
        $groups = PeerEvaluationForm::groupsFor($userPk);

        $requested = $request->query('group_id');

        // With no explicit pick, land on a group that is actually open rather
        // than on whichever row sorted first.
        $selectedGroup = filled($requested)
            ? $groups->firstWhere('id', (int) $requested)
            : ($groups->first(fn ($g) => PeerEvaluationForm::closedReason($g) === null) ?? $groups->first());

        if (filled($requested) && ! $selectedGroup) {
            return redirect()->route('peer.index')
                ->with('error', 'You are not a member of the selected group.');
        }

        $selectedGroupId = $selectedGroup->id ?? null;
        $columns = collect();
        $reflectionFields = collect();
        $members = collect();
        $answers = ['scores' => [], 'remarks' => [], 'reflections' => []];
        $closedReason = null;
        $allowsRemarks = false;
        $hasSubmitted = false;

        if ($selectedGroup) {
            $closedReason = PeerEvaluationForm::closedReason($selectedGroup);

            // A locked evaluation renders no form - just the reason and the way to
            // the OT's own report - so none of what a form is built from is
            // fetched. The criteria, the peers and the previous answers were all
            // queried and then rendered into a greyed-out grid nobody could use.
            if ($closedReason === null) {
                $membership = PeerEvaluationForm::membershipOf($selectedGroup->id, $userPk);

                $columns = PeerEvaluationForm::columnsFor($selectedGroup);
                // The remarks toggle only appears when a criterion asks for one.
                // store() gates the same way, so the column can never be shown
                // without somewhere to save it.
                $allowsRemarks = $columns->contains(fn ($column) => (bool) $column->has_remarks);
                $reflectionFields = PeerEvaluationForm::reflectionFieldsFor($selectedGroup);
                // Nobody evaluates themselves, so the evaluator's own row is dropped.
                $members = PeerEvaluationForm::peersFor($selectedGroup, $membership?->id);
                // Submitting twice is an edit (store() uses updateOrInsert), so the
                // form has to reopen showing what was saved - otherwise the second
                // submit would overwrite good answers with the default 0.
                $answers = PeerEvaluationForm::existingAnswers($selectedGroup->id, $userPk);
                $hasSubmitted = $answers['scores'] !== [];

                if (! $hasSubmitted) {
                    $answers = PeerEvaluationForm::draftAnswers($selectedGroup->id, $userPk) ?? $answers;
                }

                if ($request->old('group_id') == $selectedGroup->id) {
                    $answers['reflections'] = $this->oldReflections($request, $reflectionFields);
                }
            }
        }

        return view('admin.forms.peer_evaluation.index', compact(
            'groups',
            'columns',
            'members',
            'selectedGroupId',
            'reflectionFields',
            'selectedGroup',
            'closedReason',
            'allowsRemarks',
            'answers',
            'hasSubmitted'
        ));
    }

    /**
     * Legacy method - Add group without course/event
     */
    public function storeGroup(Request $request)
    {
        $request->validate([
            'group_name' => 'required|string|max:255',
        ]);

        DB::table('peer_groups')->insert([
            'group_name' => $request->group_name,
            'max_marks' => $request->max_marks ?? 10.00,
            'is_active' => true,
            'is_form_active' => true,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return back()->with('success', 'Group added successfully!');
    }

    /**
     * Toggle group active status
     */
    public function toggleGroup($id)
    {
        $group = DB::table('peer_groups')->where('id', $id)->first();
        DB::table('peer_groups')->where('id', $id)->update(['is_active' => !$group->is_active]);
        return response()->json(['new_state' => !$group->is_active]);
    }

    /**
     * Show group members
     */
    public function showGroupMembers($groupId)
    {
        $group = DB::table('peer_groups')->where('id', $groupId)->first();

        // A deleted group used to reach the blade as null and 500 on
        // $group->group_name - which is what a stale bookmark, or a second tab
        // left open while the group was removed, actually does.
        if (! $group) {
            return redirect()->route('admin.peer.index')
                ->with('error', 'That peer group no longer exists.');
        }

        $members = DB::table('peer_group_members')
            ->join('fc_registration_master', 'peer_group_members.member_pk', '=', 'fc_registration_master.pk')
            ->where('peer_group_members.group_id', $groupId)
            ->select('fc_registration_master.pk', 'fc_registration_master.first_name')
            ->get();

        return view('admin.forms.peer_evaluation.group_members', compact('group', 'members'));
    }

    /**
     * Add members to group
     */
    public function addMembersToGroup(Request $request, $groupId)
    {
        $request->validate([
            'member_pks' => 'required|array',
            'member_pks.*' => 'required|integer'
        ]);

        $group = DB::table('peer_groups')->where('id', $groupId)->first();

        if (! $group) {
            return back()->with('error', 'That peer group no longer exists.');
        }

        // member_pk is a student_master.pk, and the rest of the row is a copy of
        // that student. This used to insert group_id + member_pk alone, leaving
        // user_id NULL - and user_id is the login handle every OT-facing query
        // matches on (PeerGroupSource::EVALUATOR_JOIN), so a member added here
        // could never open the form or be credited with a score. Same columns
        // PeerGroupSource::syncMembers() writes, so both paths agree.
        $students = DB::table('student_master')
            ->whereIn('pk', $request->member_pks)
            ->get(['pk', 'first_name', 'middle_name', 'last_name', 'generated_OT_code', 'user_id'])
            ->keyBy('pk');

        $courseName = $group->course_id
            ? DB::table('course_master')->where('pk', $group->course_id)->value('course_name')
            : null;
        $eventName = $group->event_id
            ? DB::table('peer_events')->where('id', $group->event_id)->value('event_name')
            : null;

        $skipped = 0;

        foreach ($request->member_pks as $memberPk) {
            $student = $students->get($memberPk);

            if (! $student) {
                $skipped++;
                continue;
            }

            $name = trim(preg_replace('/\s+/', ' ', implode(' ', array_filter([
                $student->first_name, $student->middle_name, $student->last_name,
            ]))));

            DB::table('peer_group_members')->updateOrInsert(
                [
                    'group_id' => $groupId,
                    'member_pk' => $memberPk,
                ],
                [
                    'user_name' => $name ?: 'Unnamed',
                    'ot_code' => $student->generated_OT_code,
                    'user_id' => $student->user_id,
                    'course_name' => $courseName,
                    'event_name' => $eventName,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        // Tell the people just added — but only them, not the whole group, or
        // every existing member would be pinged again each time one person is
        // added. They get "you can fill it now" if the form is open and "you have
        // been added, it opens on <date>" if it is not; announceGroup() decides.
        app(PeerEvaluationNotifier::class)
            ->announceGroup((int) $groupId, array_map('intval', $request->member_pks));

        if ($skipped > 0) {
            return back()->with(
                'error',
                $skipped . ' of the selected people are not in student_master and were not added.'
            );
        }

        return back()->with('success', 'Members added to group successfully!');
    }


    /**
     * Remove member from group
     */
    public function removeMemberFromGroup($groupId, $memberPk)
    {
        DB::table('peer_group_members')
            ->where('group_id', $groupId)
            ->where('member_pk', $memberPk)
            ->delete();

        return back()->with('success', 'Member removed from group successfully!');
    }

    /**
     * Show import members view
     */
    public function importMembersView($groupId)
    {
        // The model, not a raw row: the page prints $group->course / ->event,
        // which a DB::table() row doesn't have, so both always read as blank.
        $group = PeerGroup::with(['course', 'event'])->find($groupId);

        // Same null-group 500 as showGroupMembers() above.
        if (! $group) {
            return redirect()->route('admin.peer.index')
                ->with('error', 'That peer group no longer exists.');
        }

        return view('admin.forms.peer_evaluation.import_members', compact('group'));
    }

    /**
     * Import members from Excel
     */
    public function importExcel(Request $request, $groupId)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv'
        ]);

        try {
            Excel::import(new PeerGroupMembersImport($groupId), $request->file('excel_file'));
            return back()->with('success', 'Excel file imported successfully!');
        } catch (\Exception $e) {
            return back()->with('error', 'Error importing file: ' . $e->getMessage());
        }
    }

    /**
     * Download template for peer group members
     */
    public function PeerDownloadTemplate(): StreamedResponse
    {
        $headers = [
            'user_id',
            'user_name',
            'ot_code',
            'course_name',
            'event_name'
        ];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($headers, NULL, 'A1');

        $lastColumn = $sheet->getHighestColumn();
        $lastRow    = $sheet->getHighestRow();

        $sheet->getStyle("A1:{$lastColumn}{$lastRow}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'FF000000'],
                ],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '000000']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '99CCFF'],
            ],
        ]);

        foreach (range('A', $lastColumn) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, 'peer_group_members_template.xlsx');
    }

    /**
     * "My Groups" - every peer group this OT belongs to, open or not.
     *
     * Rows link straight into peer.index; that is the one OT-facing form, and
     * this screen only decides which group it opens on. Closed groups are still
     * listed, with the reason, rather than silently disappearing.
     */
    public function user_groups()
    {
        $groups = PeerEvaluationForm::groupsFor((int) auth()->user()->pk)
            ->map(function ($group) {
                $group->closed_reason = PeerEvaluationForm::closedReason($group);

                return $group;
            });

        return view('admin.forms.peer_evaluation.user_groups', compact('groups'));
    }

    /**
     * Legacy deep link: /peer/evaluate/{group}.
     *
     * The view this rendered (peer_evaluation.user_evaluation) has never existed
     * in the repo, so every hit on this route was a 500. There is one OT-facing
     * form and it is peer.index, so send the caller there instead of building a
     * second half of the same screen. The route stays so old links keep working.
     */
    public function user_evaluation($groupId)
    {
        return redirect()->route('peer.index', ['group_id' => (int) $groupId]);
    }

    /**
     * My Peer Ratings: what their peers scored one OT, once an admin shares it.
     *
     * Until then the page says so and shows none of it. The OT's own submission
     * (the ratings they gave, their reflections) is always theirs to read.
     */
    public function user_report($groupId)
    {
        $userPk = (int) auth()->user()->pk;

        // Membership through the login handle, same as everywhere else - and the
        // reason this cannot be reached for somebody else's group. groupsFor()
        // also drops anything an admin has deactivated, so a retired evaluation
        // is unreachable here as well as unlisted.
        $group = PeerEvaluationForm::groupsFor($userPk)->firstWhere('id', (int) $groupId);

        if (! $group) {
            return redirect()->route('peer.user_groups')
                ->with('error', 'That evaluation is not available to you.');
        }

        // Null while the evaluation is still open. The view shows it as a badge
        // when there is one, so it stays optional rather than required.
        $closedReason = PeerEvaluationForm::closedReason($group);

        $membership = PeerEvaluationForm::membershipOf((int) $group->id, $userPk);

        if (! $membership) {
            return redirect()->route('peer.user_groups')
                ->with('error', 'You are not a member of that group.');
        }

        $summary = $membership->is_shared
            ? PeerEvaluationForm::receivedSummary($group, $membership)
            : ['criteria' => PeerEvaluationForm::columnsFor($group)];

        // The OT's OWN submission - whom they scored, what they gave, and their
        // reflection answers. Their own data, so naming the peers costs no
        // anonymity; the received side above stays unattributed.
        $given = PeerEvaluationForm::existingAnswers((int) $group->id, $userPk);

        return view('admin.forms.peer_evaluation.my_report', $summary + [
            'group' => $group,
            'member' => $membership,
            'closedReason' => $closedReason,
            'peers' => PeerEvaluationForm::peersFor($group, (int) $membership->id),
            'given' => $given,
            'reflectionFields' => PeerEvaluationForm::reflectionFieldsFor($group),
        ]);
    }

    /**
     * View all submissions for a group
     */
    // public function viewSubmissions($groupId)
    // {
    //     $groups = DB::table('peer_groups')
    //         ->select('id', 'group_name', 'is_active')
    //         ->get();

    //     if ($groups->isEmpty()) {
    //         return redirect()->back()->with('error', 'Group not found.');
    //     }

    //     $members = DB::table('peer_group_members')
    //         ->leftJoin('user_credentials', 'peer_group_members.user_id', '=', 'user_credentials.pk')
    //         ->where('peer_group_members.group_id', $groupId)
    //         ->select(
    //             'peer_group_members.id',
    //             'peer_group_members.member_pk',
    //             'peer_group_members.user_name as first_name',
    //             'peer_group_members.user_id',
    //             'peer_group_members.ot_code',
    //             'user_credentials.first_name as user_full_name',
    //             'user_credentials.last_name as user_last_name'
    //         )
    //         ->get();

    //     $columns = DB::table('peer_columns')->where('is_visible', 1)->get();

    //     $scores = DB::table('peer_scores')
    //         ->leftJoin('user_credentials', 'peer_scores.evaluator_id', '=', 'user_credentials.pk')
    //         ->where('peer_scores.group_id', $groupId)
    //         ->select(
    //             'peer_scores.*',
    //             'user_credentials.first_name as evaluator_first_name',
    //             'user_credentials.last_name as evaluator_last_name'
    //         )
    //         ->get();

    //     $reflectionFields = DB::table('peer_reflection_fields')->where('is_active', 1)->get();

    //     $reflectionResponses = DB::table('reflection_responses')
    //         ->leftJoin('user_credentials', 'reflection_responses.evaluator_id', '=', 'user_credentials.pk')
    //         ->where('reflection_responses.group_id', $groupId)
    //         ->select(
    //             'reflection_responses.*',
    //             'user_credentials.first_name as evaluator_first_name',
    //             'user_credentials.last_name as evaluator_last_name'
    //         )
    //         ->get()
    //         ->keyBy(function ($item) {
    //             return $item->evaluator_id . '-' . $item->field_id;
    //         });

    //     $selectedGroupId = $groupId;

    //     return view('admin.forms.peer_evaluation.view_submissions', compact(
    //         'groups',
    //         'members',
    //         'columns',
    //         'scores',
    //         'selectedGroupId',
    //         'reflectionFields',
    //         'reflectionResponses'
    //     ));
    // }

    public function viewSubmissions($groupId)
    {
      //  dd('ddd');
        $groups = DB::table('peer_groups')
            ->select('id', 'group_name', 'is_active', 'course_id', 'event_id')
            ->get();
            // print_r($groups); exit;

        if ($groups->isEmpty()) {
            return redirect()->back()->with('error', 'Group not found.');
        }

       

        // Get the specific group to access its course_id and event_id
        $currentGroup = DB::table('peer_groups')->where('id', $groupId)->first();

        if (!$currentGroup) {
            return redirect()->back()->with('error', 'Group not found.');
        }
       
        $members = DB::table('peer_group_members')
            ->leftJoin('user_credentials', 'peer_group_members.user_id', '=', 'user_credentials.pk')
            ->where('peer_group_members.group_id', $groupId)
            ->select(
                'peer_group_members.id',
                'peer_group_members.member_pk',
                'peer_group_members.user_name as first_name',
                'peer_group_members.user_id',
                'peer_group_members.ot_code',
                'user_credentials.first_name as user_full_name',
                'user_credentials.last_name as user_last_name'
            )
            ->get();
            // print_r($members);
            

        // Whatever the OTs were actually scored on. This used to scope on
        // course/event only, so a column belonging to a DIFFERENT group of the
        // same course showed up as an empty extra column on this grid.
        // PeerEvaluationForm is the same reader the form itself renders from.
        $columns = PeerEvaluationForm::columnsFor($currentGroup);


        $scores = DB::table('peer_scores')
            ->leftJoin('user_credentials', 'peer_scores.evaluator_id', '=', 'user_credentials.pk')
            ->where('peer_scores.group_id', $groupId)
            ->select(
                'peer_scores.*',
                'user_credentials.first_name as evaluator_first_name',
                'user_credentials.last_name as evaluator_last_name'
            )
            ->get();
            // print_r($scores); exit;
                

        // Same scoping as the columns above, for the same reason.
        $reflectionFields = PeerEvaluationForm::reflectionFieldsFor($currentGroup);


        $reflectionResponses = DB::table('reflection_responses')
            ->leftJoin('user_credentials', 'reflection_responses.evaluator_id', '=', 'user_credentials.pk')
            ->where('reflection_responses.group_id', $groupId)
            ->select(
                'reflection_responses.*',
                'user_credentials.first_name as evaluator_first_name',
                'user_credentials.last_name as evaluator_last_name'
            )
            ->get()
            ->keyBy(function ($item) {
                return $item->evaluator_id . '-' . $item->field_id;
            });
           

        $selectedGroupId = $groupId;
     
        return view('admin.forms.peer_evaluation.view_submissions', compact(
            'groups',
            'members',
            'columns',
            'scores',
            'selectedGroupId',
            'reflectionFields',
            'reflectionResponses',
            'currentGroup' // Pass the current group to access course/event info in view
        ));
    }

    /**
     * Export submissions in various formats
     */
    public function exportSubmissions(Request $request, $groupId)
    {
        $group = DB::table('peer_groups')->where('id', $groupId)->first();

        if (! $group) {
            return back()->with('error', 'That peer group no longer exists.');
        }

        // The format arrives as a query string, so it can be absent or anything
        // at all. It used to be passed straight through to the download
        // filename: no format meant a file called "..._submissions." and
        // PhpSpreadsheet blew up with "No ReaderType or WriterType could be
        // detected". Only the two the screen offers are accepted.
        $format = strtolower((string) $request->input('format'));

        if (! in_array($format, ['xlsx', 'csv', 'pdf'], true)) {
            return back()->with('error', 'Pick Excel or CSV before exporting.');
        }

        $members = DB::table('peer_group_members')
            ->leftJoin('user_credentials', function ($join) {
                $join->whereRaw(\App\Support\PeerGroupSource::EVALUATOR_JOIN);
            })
            ->where('peer_group_members.group_id', $groupId)
            ->select(
                'peer_group_members.id',
                'peer_group_members.member_pk',
                'peer_group_members.user_name as first_name',
                'peer_group_members.user_id',
                'peer_group_members.ot_code',
                'user_credentials.first_name as user_full_name',
                'user_credentials.last_name as user_last_name'
            )
            ->get();

        // Was DB::table('peer_columns')->get(): every column in the system,
        // including other courses'. The export has to show the same criteria the
        // OTs were actually scored on, which is what the form itself renders.
        $columns = PeerEvaluationForm::columnsFor($group);

        $scores = DB::table('peer_scores')
            ->leftJoin('user_credentials', 'peer_scores.evaluator_id', '=', 'user_credentials.pk')
            ->where('peer_scores.group_id', $groupId)
            ->select(
                'peer_scores.*',
                'user_credentials.first_name as evaluator_first_name',
                'user_credentials.last_name as evaluator_last_name'
            )
            ->get();

        // Same reason as the columns above: scoped to this group, not every
        // active field in the system.
        $reflectionFields = PeerEvaluationForm::reflectionFieldsFor($group);

        $reflectionResponses = DB::table('reflection_responses')
            ->leftJoin('user_credentials', 'reflection_responses.evaluator_id', '=', 'user_credentials.pk')
            ->where('reflection_responses.group_id', $groupId)
            ->select(
                'reflection_responses.*',
                'user_credentials.first_name as evaluator_first_name',
                'user_credentials.last_name as evaluator_last_name'
            )
            ->get()
            ->keyBy(function ($item) {
                return $item->evaluator_id . '-' . $item->field_id;
            });

        $groupName = $group->group_name ?? 'Group';

        if ($format === 'pdf') {
            $pdf = PDF::loadView('admin.forms.peer_evaluation.export_pdf', [
                'members' => $members,
                'columns' => $columns,
                'scores' => $scores,
                'groupName' => $groupName,
                'reflectionFields' => $reflectionFields,
                'reflectionResponses' => $reflectionResponses
            ]);
            return $pdf->download($groupName . '_submissions.pdf');
        } else {
            return Excel::download(new PeerEvaluationExport(
                $members,
                $columns,
                $scores,
                $groupName,
                $reflectionFields,
                $reflectionResponses
            ), $groupName . '_submissions.' . $format);
        }
    }
}
