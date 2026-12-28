<?php

namespace App\Services\COE;

use App\Models\COE\EvaluationMark;
use App\Models\ExaminationDrive;
use App\Models\ExaminationDriveComponentMap;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;

/**
 * COE → Examination Management → Evaluation & Marks: the Director Assessment,
 * entered by the Training Section (TI) and sent to COE.
 *
 *   00 Faculty                  faculty components of the drive's subject: marks entered and
 *                               approved on Result Entry (shown here read-only). A Director
 *                               paper with Evaluation Through = Faculty is approved by its
 *                               faculty into STATUS_FACULTY_APPROVED and reviewed here: the TI
 *                               keeps or corrects that mark, adds remarks and sends it on.
 *   01 TI · Director assessment the Training Section reviews each mapped OT (notices &
 *                               memos, photo, faculty marks) and enters the Director's overall
 *                               marks and remarks. A draft may be saved at any time; Send to
 *                               COE waits until every faculty mark of the OT is approved
 *                               (2026-12-01: faculty → Reviewer → moderation).
 *   02 COE                      Send to COE locks them (bells to COE and the OTs); from
 *                               there they count like
 *                               any approved mark (Result Compilation, Marks
 *                               Moderation, Merit & Ranking part B, marksheets)
 *
 * Storage is the same table as the faculty marks': one coe_evaluation_marks row per OT on the
 * Director component (ResultMarksService::isDirectorComponent()). Save draft =
 * STATUS_DRAFT, Send to COE = STATUS_APPROVED; the remarks are its `remarks`.
 *
 * One review row is one OT × one Director component (drive + subject).
 */
class DirectorAssessmentService
{
    /** Who evaluates the Director component, as Marks Moderation and the screens name it. */
    public const EVALUATOR = 'Training Section';

    /** Who works this screen (the Training Section): the route's permission. */
    public const PERMISSION = 'coe_evaluation_marks';

    /** "Director assessment ready" bell: type, module (reference = the Director component map id). */
    public const READY_TYPE = 'coe_result_entry';

    public const READY_MODULE = 'DirectorAssessmentReady';

    /** Result Compilation's Notify for Pending, to the Training Section: one paper (reference = map id) / a course. */
    public const PENDING_MODULE = 'DirectorAssessmentPending';

    public const COURSE_MODULE = 'DirectorAssessment';

    /** coe_evaluation_marks.remarks is varchar(500). */
    public const REMARKS_MAX = 500;

    /** The Director's mark is out of this (2026-12-03, "abhi ke liye 100"). */
    public const DIRECTOR_MAX = 100;

    /**
     * Component Master row the Director rows point at (coe_evaluation_marks needs a real
     * component). Made inactive, so no setup offers it; found by this name only to reuse it.
     * Which row is the Director's is told by its source, never by this name.
     */
    public const DIRECTOR_COMPONENT = "Director's Assessment (Training Section)";

    public function __construct(private ResultMarksService $results)
    {
    }

    /**
     * Gives every subject of each CC-approved Director Assessment drive its Director row, once
     * (2026-12-03): Evaluation Through = Training Section, max DIRECTOR_MAX, no faculty, no exam
     * slot (it opens with the drive's end date). Every other component stays the faculty's.
     * Results then count faculty marks + the Director's mark. Reloads the drives' componentMaps
     * (with the row) when it adds one. Idempotent; a failure is logged and never blocks a page.
     *
     * @template T of iterable<ExaminationDrive>
     * @param  T  $drives  loaded with ExaminationDrive::resultRelations()
     * @return T
     */
    public static function ensureRows(iterable $drives): iterable
    {
        foreach ($drives as $drive) {
            if ($drive->cc_status !== ExaminationDrive::CC_APPROVED || ! ResultMarksService::isDirectorAssessment($drive->loadMissing('examinationType'))) {
                continue;
            }
            try {
                $maps = ExaminationDriveComponentMap::withoutGlobalScope(ExaminationDriveComponentMap::HIDE_DIRECTOR)
                    ->where('examination_drive_id', $drive->id)->get(['subject_master_pk', 'source']);
                $missing = $maps->reject(fn ($m) => $m->isDirectorRow())->pluck('subject_master_pk')->filter()->unique()
                    ->diff($maps->filter(fn ($m) => $m->isDirectorRow())->pluck('subject_master_pk'));
                if ($missing->isEmpty()) {
                    continue;
                }
                $component = self::directorComponentPk();
                foreach ($missing as $subjectPk) {
                    DB::table('examination_drive_component_maps')->insertOrIgnore([
                        'examination_drive_id' => $drive->id,
                        'subject_master_pk' => $subjectPk,
                        'faculty_master_pk' => null,
                        'component_master_pk' => $component,
                        'max_marks' => self::DIRECTOR_MAX,
                        'passing_marks' => ResultMarksService::passingMarks(self::DIRECTOR_MAX, null),
                        'source' => ExaminationDriveComponentMap::DIRECTOR_SOURCE,
                        'weightage' => 0,
                        'created_date' => now(),
                        'modified_date' => now(),
                    ]);
                }
                $drive->unsetRelation('componentMaps');
                $drive->load([
                    'componentMaps' => fn ($q) => $q->withoutGlobalScope(ExaminationDriveComponentMap::HIDE_DIRECTOR),
                    'componentMaps.component', 'componentMaps.subject', 'componentMaps.faculty',
                ]);
            } catch (\Throwable $e) {
                Log::error('Director Assessment row not added', ['drive' => $drive->id, 'error' => $e->getMessage()]);
            }
        }

        return $drives;
    }

    private static function directorComponentPk(): int
    {
        return (int) (DB::table('component_master')->where('component_name', self::DIRECTOR_COMPONENT)->value('pk')
            ?? DB::table('component_master')->insertGetId(['component_name' => self::DIRECTOR_COMPONENT, 'active_inactive' => 0], 'pk'));
    }

    /**
     * Director columns open for review: on an Active, CC-approved Director Assessment
     * drive, whose exam is over; entered here (Sargam 2.0) or evaluated by a faculty and
     * reviewed here (Faculty, `col['reviewed']`). Keyed by column key.
     *
     * @return array<string, array{col:array, drive:ExaminationDrive, map:ExaminationDriveComponentMap}>
     */
    private function columns(): array
    {
        $out = [];
        $this->nextOpening = null;
        // Re-exam drives too (2026-12-01): only their candidates are listed (mapped()).
        foreach ($this->results->entryDrives(null, true) as $drive) {
            foreach ($drive->componentMaps->sortBy('id') as $map) {
                if (! ResultMarksService::isDirectorComponent($drive, $map)) {
                    continue;
                }
                if ($this->results->examOver($drive, $map)) {
                    $col = $this->results->column($drive, $map);
                    $out[$col['key']] = ['col' => $col, 'drive' => $drive, 'map' => $map];
                } elseif (($end = $map->slotEnd()) !== null && ($this->nextOpening === null || $end->lt($this->nextOpening))) {
                    // Opens at a minute of the day: a cached sheet must not outlive it.
                    $this->nextOpening = $end->copy();
                }
            }
        }

        return $out;
    }

    /**
     * When the next Director column opens by its exam slot (to the minute), as found by the
     * last sheet() / review(); null = none today. An exam that ends by date opens at
     * midnight. Lets a cached sheet (DirectorAssessmentController) expire at that minute.
     */
    public ?\Carbon\Carbon $nextOpening = null;

    /**
     * The review table: courses, examinations (drives) and subjects to filter on, and one
     * row per OT × Director column, in drive, subject and OT-code order, split into
     * Pending and Completed (sent to COE). No course = every course (the default: the
     * list of all Director assessments); a filter that matches nothing falls back to All.
     *
     * @return array{courses:array<int,string>, coursePk:?int, drives:array<int,string>, drivePk:?int, subjects:array<int,string>, subjectPk:?int, rows:list<array>, pendingCount:int, completedCount:int, max:?float}
     */
    public function sheet(?int $coursePk, ?int $drivePk, ?int $subjectPk = null): array
    {
        $all = $this->columns();
        $courses = collect($all)->mapWithKeys(fn ($c) => [$c['col']['course_pk'] => $c['col']['course']])
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();
        $coursePk = isset($courses[$coursePk]) ? $coursePk : null;

        $columns = $coursePk ? array_filter($all, fn ($c) => $c['col']['course_pk'] === $coursePk) : $all;
        // Under All courses a drive is named with its course (drive names repeat across courses).
        $drives = collect($columns)->mapWithKeys(fn ($c) => [$c['col']['drive_id'] => $c['col']['drive']
            .($coursePk ? '' : ' · '.$c['col']['course_short'])])->all();
        $drivePk = isset($drives[$drivePk]) ? $drivePk : null;
        if ($drivePk) {
            $columns = array_filter($columns, fn ($c) => $c['col']['drive_id'] === $drivePk);
        }
        $subjects = collect($columns)->mapWithKeys(fn ($c) => [$c['col']['subject_pk'] => $c['col']['subject']])
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();
        $subjectPk = isset($subjects[$subjectPk]) ? $subjectPk : null;
        if ($subjectPk) {
            $columns = array_filter($columns, fn ($c) => $c['col']['subject_pk'] === $subjectPk);
        }

        $rows = $this->rows($columns);
        $done = count(array_filter($rows, fn ($r) => $r['sent']));

        $maxes = array_unique(array_column($rows, 'max'));

        return [
            'courses' => $courses,
            'coursePk' => $coursePk,
            'drives' => $drives,
            'drivePk' => $drivePk,
            'subjects' => $subjects,
            'subjectPk' => $subjectPk,
            'rows' => $rows,
            'pendingCount' => count($rows) - $done,
            'completedCount' => $done,
            'max' => count($maxes) === 1 ? (float) reset($maxes) : null,
        ];
    }

    /**
     * One OT's review (the OT profile): its row, the notices and memos on record, and
     * the rows before and after it in the table it was opened from (same course,
     * drive, subject and tab).
     *
     * @return array{row:array, notices:\Illuminate\Support\Collection, memos:\Illuminate\Support\Collection, prev:?array, next:?array, position:int, total:int}|null
     */
    public function review(string $key, int $student, ?int $coursePk, ?int $drivePk, bool $completed, ?int $subjectPk = null): ?array
    {
        $all = $this->columns();
        if (! isset($all[$key])) {
            return null;
        }
        $sheet = $this->sheet($coursePk, $drivePk, $subjectPk);
        $isThis = fn ($r) => $r['key'] === $key && $r['student'] === $student;
        // The tab's rows, plus this one wherever it is now: one just sent to COE has left
        // Pending, but Previous / Next still go on from its place in the table.
        $list = array_values(array_filter($sheet['rows'], fn ($r) => $r['sent'] === $completed || $isThis($r)));

        $at = null;
        foreach ($list as $i => $r) {
            if ($isThis($r)) {
                $at = $i;
                break;
            }
        }
        if ($at === null) {
            // Not on this course / examination filter: show it alone.
            $row = collect($this->rows([$key => $all[$key]]))->firstWhere('student', $student);
            if ($row === null) {
                return null;
            }
            $list = [$row];
            $at = 0;
        }

        return [
            'row' => $list[$at],
            'notices' => $this->notices($student),
            'memos' => $this->memos($student),
            'prev' => $list[$at - 1] ?? null,
            'next' => $list[$at + 1] ?? null,
            'position' => $at + 1,
            'total' => count($list),
        ];
    }

    /**
     * One row per mapped OT × Director column, with the OT's faculty marks on the same drive
     * and subject (`faculty`, read-only) and whether they are all approved (`faculty_ready`):
     * Send to COE waits for them (2026-12-01).
     *
     * @param  array<string, array{col:array, drive:ExaminationDrive, map:ExaminationDriveComponentMap}>  $columns
     * @return list<array<string, mixed>>
     */
    private function rows(array $columns): array
    {
        if ($columns === []) {
            return [];
        }
        $driveIds = array_values(array_unique(array_map(fn ($c) => $c['col']['drive_id'], $columns)));
        $marks = $this->results->marks($driveIds);

        $participants = [];
        foreach ($columns as $c) {
            $participants += $this->results->participants($c['drive']);
        }
        $people = $this->people(array_keys($participants));

        $rows = [];
        foreach ($columns as $key => $c) {
            $col = $c['col'];
            $facultyMaps = $this->facultyMaps($c['drive'], $col['subject_pk']);
            $sno = 0;
            foreach ($this->mapped($c['drive'], $col['subject_pk']) as $pk => $p) {
                $sno++;
                $mark = $marks[$key][$pk] ?? null;
                $person = $people[$pk] ?? ['photo' => null, 'notices' => 0, 'memos' => 0];
                $faculty = $this->facultyMarks($c['drive'], $facultyMaps, $marks, $pk, $p);
                $rows[] = [
                    'key' => $key,
                    'student' => $pk,
                    'sno' => $sno,
                    'code' => $p['uniques'][$col['subject_pk']],
                    'roll' => $p['roll'],
                    'name' => html_entity_decode($p['name'], ENT_QUOTES | ENT_HTML5),
                    'photo' => $person['photo'],
                    'map_id' => (int) $c['map']->id,
                    'drive_id' => $col['drive_id'],
                    'drive' => $col['drive'],
                    'course_pk' => $col['course_pk'],
                    'course' => $col['course_short'],
                    'subject_pk' => $col['subject_pk'],
                    'subject' => $col['subject'],
                    'component' => $col['component'],
                    'max' => $col['max'],
                    'notices' => $person['notices'],
                    'memos' => $person['memos'],
                    'mark' => $mark,
                    // A reviewed (faculty-evaluated) paper: the TI's own review marks; the
                    // faculty's stay in `marks` and show in the faculty columns.
                    'marks' => ! empty($col['reviewed']) ? $mark?->review_marks : $mark?->marks,
                    'note' => trim((string) ((! empty($col['reviewed']) ? $mark?->review_remarks : $mark?->remarks) ?? '')),
                    'sent' => (bool) $mark?->isApproved(),
                    'faculty' => $faculty,
                    'faculty_ready' => collect($faculty)->every(fn ($f) => $f['state'] === 'approved'),
                    // Evaluated by a faculty: the TI reviews their approved mark (it never starts one).
                    'reviewed' => ! empty($col['reviewed']),
                    'absent' => (bool) $mark?->is_absent,
                    // Figma: Course / attendance, Source / faculty, Faculty remarks.
                    'attendance' => collect($faculty)->contains('absent', true) ? 'Absent' : 'Present',
                    'sources' => collect($faculty)->pluck('source')->unique()->values()->all(),
                    'evaluators' => collect($faculty)->pluck('by')->flatten()->map(fn ($n) => trim((string) $n))->filter()->unique()->values()->all(),
                    'faculty_remarks' => collect($faculty)->filter(fn ($f) => $f['remarks'] !== '')
                        ->map(fn ($f) => count($faculty) > 1 ? $f['component'].': '.$f['remarks'] : $f['remarks'])->values()->all(),
                ];
            }
        }

        return $rows;
    }

    /**
     * The faculty components of a Director drive's subject: every component there except the
     * Director row the Training Section enters (ResultMarksService::isDirectorComponent()),
     * whatever their name or exam date. Their marks must all be approved before the Director
     * assessment goes to COE.
     *
     * @return list<ExaminationDriveComponentMap>
     */
    private function facultyMaps(ExaminationDrive $drive, int $subjectPk): array
    {
        return $drive->componentMaps->where('subject_master_pk', $subjectPk)->sortBy('id')
            ->reject(fn ($m) => ResultMarksService::isDirectorComponent($drive, $m))->values()->all();
    }

    /**
     * One OT's faculty marks on those components: label, max, value ('AB' when absent; null
     * until approved), state approved / draft / missing, exam over or not, and who enters it.
     *
     * @param  list<ExaminationDriveComponentMap>  $maps
     * @return list<array{component:string, max:float, value:float|string|null, state:string, over:bool, by:string[]}>
     */
    private function facultyMarks(ExaminationDrive $drive, array $maps, array $marks, int $pk, array $p): array
    {
        $out = [];
        foreach ($maps as $map) {
            $key = $drive->id.':'.$map->subject_master_pk.':'.$map->component_master_pk;
            $m = $marks[$key][$pk] ?? null;
            $out[] = [
                'component' => CourseParticipants::plainName($map->component->component_name ?? ''),
                'topic' => trim((string) $map->topic),
                'max' => (float) $map->max_marks,
                'value' => $m?->isLocked() ? ($m->is_absent ? 'AB' : $m->marks) : null,
                'state' => $m === null ? 'missing' : ($m->isLocked() ? 'approved' : 'draft'),
                'over' => $this->results->examOver($drive, $map),
                'by' => $this->results->evaluatorNames($map, $p),
                // Figma's Source / faculty: Faculty, Sargam 2.0, GYAAN… (Evaluation Through).
                'source' => trim((string) $map->source) ?: 'Faculty',
                'absent' => (bool) $m?->isLocked() && (bool) $m->is_absent,
                'remarks' => $m?->isLocked() ? trim((string) ($m->remarks ?? '')) : '',
            ];
        }

        return $out;
    }

    /** "Discipline, Journaling": the faculty components an OT still waits for. */
    public static function facultyWaiting(array $row): string
    {
        return collect($row['faculty'] ?? [])->where('state', '!=', 'approved')->pluck('component')->implode(', ');
    }

    /**
     * The drive's mapped OTs on a subject: a roll number and that subject's Unique Participant
     * Code (codes are per subject). Only they are assessed here.
     *
     * @return array<int, array<string, mixed>>
     */
    private function mapped(ExaminationDrive $drive, int $subjectPk): array
    {
        $mapped = array_filter($this->results->participants($drive), fn ($p) => ResultMarksService::isMapped($p, $subjectPk));
        // A re-exam drive: only its candidates for the subject.
        $id = (int) $drive->id;
        if (! array_key_exists($id, $this->reexamCandidates)) {
            $this->reexamCandidates[$id] = ReexamService::seatingBySubject($id);
        }

        return $this->reexamCandidates[$id] === null ? $mapped
            : array_intersect_key($mapped, array_flip($this->reexamCandidates[$id][$subjectPk] ?? []));
    }

    /** @var array<int, array<int, list<int>>|null> drive id => re-exam candidates per subject (null: not a re-exam) */
    private array $reexamCandidates = [];

    /**
     * Director assessments not yet sent to COE on one Director component (Result Compilation's
     * Notify for Pending): [student pk => code] of the mapped OTs, and how many OTs of the
     * course have no code for the subject (they can't be assessed until they get one).
     * Null when the column is not open (not a Director component, or its exam is not over).
     *
     * @return array{pending:array<int,string>, unmapped:int}|null
     */
    public function pendingOn(ExaminationDrive $drive, ExaminationDriveComponentMap $map, ?int $studentPk = null): ?array
    {
        $key = $drive->id.':'.$map->subject_master_pk.':'.$map->component_master_pk;
        $all = $this->columns();
        if (! isset($all[$key])) {
            return null;
        }
        $pending = [];
        foreach ($this->rows([$key => $all[$key]]) as $r) {
            if (! $r['sent'] && ($studentPk === null || $r['student'] === $studentPk)) {
                $pending[$r['student']] = $r['code'];
            }
        }
        $unmapped = array_filter($this->results->participants($drive), fn ($p) => ! ResultMarksService::isMapped($p, (int) $map->subject_master_pk));
        if ($studentPk !== null) {
            $unmapped = array_intersect_key($unmapped, [$studentPk => true]);
        }

        return ['pending' => $pending, 'unmapped' => count($unmapped)];
    }

    /**
     * Photo URL and how many notices / memos each OT has on record, for many OTs at once.
     *
     * @param  int[]  $students
     * @return array<int, array{photo:?string, notices:int, memos:int}>
     */
    private function people(array $students): array
    {
        if ($students === []) {
            return [];
        }
        $out = array_fill_keys($students, ['photo' => null, 'notices' => 0, 'memos' => 0]);

        DB::table('student_master')->whereIn('pk', $students)->whereNotNull('photo_path')->where('photo_path', '<>', '')
            ->pluck('photo_path', 'pk')
            ->each(function ($path, $pk) use (&$out) {
                $out[(int) $pk]['photo'] = self::photoUrl((string) $path);
            });
        foreach ($this->noticeCounts($students) as $pk => $n) {
            $out[$pk]['notices'] = $n;
        }
        foreach ($this->memoCounts($students) as $pk => $n) {
            $out[$pk]['memos'] = $n;
        }

        return $out;
    }

    /** Where an OT's registration photo is served from (as build_student_photo_url()). */
    public static function photoUrl(?string $path): ?string
    {
        $path = trim((string) $path);

        return $path === '' ? null : asset('storage/form-uploads/photo/'.ltrim($path, '/'));
    }

    /* ───────────── Notices and memos ───────────── */

    /**
     * Notices issued to the OT (the notice-memo portal's student_notice_status).
     * Same source as OTNoticeMemoService::getNotices(), without the conversations.
     */
    private function noticeQuery()
    {
        return DB::table('student_notice_status as n')->where('n.notice_memo', 1);
    }

    /** @return array<int, int> student pk => notices */
    private function noticeCounts(array $students): array
    {
        return $this->noticeQuery()->whereIn('n.student_pk', $students)
            ->groupBy('n.student_pk')->selectRaw('n.student_pk as pk, COUNT(*) as n')
            ->pluck('n', 'pk')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Memos: those a notice escalated to (student_memo_status) and those of the
     * Discipline Memo module (discipline_memo_status, active disciplines — as
     * OTNoticeMemoService::getDisciplineMemos()).
     *
     * @return array<int, int> student pk => memos
     */
    private function memoCounts(array $students): array
    {
        $out = [];
        $add = function ($rows) use (&$out) {
            foreach ($rows as $pk => $n) {
                $out[(int) $pk] = ($out[(int) $pk] ?? 0) + (int) $n;
            }
        };
        $add(DB::table('student_memo_status')->whereIn('student_pk', $students)
            ->groupBy('student_pk')->selectRaw('student_pk as pk, COUNT(*) as n')->pluck('n', 'pk'));
        $add(DB::table('discipline_memo_status as d')
            ->join('discipline_master as dm', 'dm.pk', '=', 'd.discipline_master_pk')->where('dm.active_inactive', 1)
            ->whereIn('d.student_master_pk', $students)
            ->groupBy('d.student_master_pk')->selectRaw('d.student_master_pk as pk, COUNT(*) as n')->pluck('n', 'pk'));

        return $out;
    }

    /** @return \Illuminate\Support\Collection<int, object{date:?string, course:?string, topic:?string, status:?int}> */
    public function notices(int $student)
    {
        return $this->noticeQuery()->where('n.student_pk', $student)
            ->leftJoin('course_master as cm', 'cm.pk', '=', 'n.course_master_pk')
            ->leftJoin('timetable as t', 't.pk', '=', 'n.subject_topic')
            ->orderByDesc('n.date_')->orderByDesc('n.pk')
            ->get(['n.pk', 'n.date_ as date', 'cm.course_name as course', 't.subject_topic as topic', 'n.status']);
    }

    /** @return \Illuminate\Support\Collection<int, object{kind:string, date:?string, course:?string, topic:?string, status:?int, conclusion:?string, remark:?string}> */
    public function memos(int $student)
    {
        $notice = DB::table('student_memo_status as m')->where('m.student_pk', $student)
            ->leftJoin('course_master as cm', 'cm.pk', '=', 'm.course_master_pk')
            ->leftJoin('student_notice_status as n', 'n.pk', '=', 'm.student_notice_status_pk')
            ->leftJoin('timetable as t', 't.pk', '=', 'n.subject_topic')
            ->leftJoin('memo_conclusion_master as mc', 'mc.pk', '=', 'm.memo_conclusion_master_pk')
            ->get(['m.pk', 'm.date as date', 'cm.course_name as course', 't.subject_topic as topic', 'm.status',
                'mc.discussion_name as conclusion', 'm.conclusion_remark as remark'])
            ->map(fn ($m) => (object) ((array) $m + ['kind' => 'Memo']));

        $discipline = DB::table('discipline_memo_status as d')->where('d.student_master_pk', $student)
            ->join('discipline_master as dm', 'dm.pk', '=', 'd.discipline_master_pk')->where('dm.active_inactive', 1)
            ->leftJoin('course_master as cm', 'cm.pk', '=', 'd.course_master_pk')
            ->leftJoin('memo_conclusion_master as mc', 'mc.pk', '=', 'd.conclusion_type_pk')
            ->get(['d.pk', 'd.date as date', 'cm.course_name as course', 'dm.discipline_name as topic', 'd.status',
                'mc.discussion_name as conclusion', 'd.conclusion_remark as remark'])
            ->map(fn ($m) => (object) ((array) $m + ['kind' => 'Discipline memo']));

        return $notice->concat($discipline)->sortByDesc('date')->values();
    }

    /* ───────────── Save draft / Send to COE ───────────── */

    /**
     * Save the Director's marks and remarks typed for some OTs; send the cells in
     * $send ("key|student") to COE after. All or nothing: any error writes nothing.
     *
     * $marks / $remarks are column key => student pk => text; a cell left out of one
     * keeps what it has. Marks are 0..max with up to 2 decimals ('' clears). A cell
     * already sent to COE is locked. Send to COE needs marks and remarks.
     *
     * @param  string[]  $send
     * @return array{saved:int, sent:int, errors:array<string, string>} errors keyed "key|student", or "_"
     */
    public function save(User $user, array $marks, array $remarks, array $send = []): array
    {
        // The Director's remarks need coe_evaluation_marks.remarks (DBA DDL, no migration).
        if (! ResultMarksService::remarksEnabled()) {
            return $this->refuse("Director's remarks can't be saved yet: the database is missing coe_evaluation_marks.remarks. Ask the DBA to add it.");
        }

        $all = $this->columns();
        $cells = [];
        foreach ([$marks, $remarks] as $input) {
            foreach ($input as $key => $students) {
                if (! isset($all[$key]) || ! is_array($students)) {
                    return $this->refuse('This Director assessment is no longer open. Reload the page.');
                }
                foreach (array_keys($students) as $student) {
                    $cells[$key.'|'.(int) $student] = [$key, (int) $student];
                }
            }
        }
        foreach (array_unique($send) as $cell) {
            [$key, $student] = array_pad(explode('|', (string) $cell, 2), 2, null);
            if (! isset($all[$key]) || ! ctype_digit((string) $student)) {
                return $this->refuse('This Director assessment is no longer open. Reload the page.');
            }
            $cells[$key.'|'.(int) $student] = [$key, (int) $student];
        }
        if ($cells === []) {
            return ['saved' => 0, 'sent' => 0, 'errors' => []];
        }

        // Only OTs of the course, and their rows as the table shows them (eligibility).
        $keys = array_values(array_unique(array_column($cells, 0)));
        $rows = collect($this->rows(array_intersect_key($all, array_flip($keys))))
            ->keyBy(fn ($r) => $r['key'].'|'.$r['student']);
        $errors = [];
        $changes = [];
        foreach ($cells as $cell => [$key, $student]) {
            if (! $rows->has($cell)) {
                return $this->refuse('Some of these OTs are not on this list: only OTs with a roll number and a Unique Participant Code for the subject are assessed. Reload the page.');
            }
            $max = $all[$key]['col']['max'];
            $change = [];
            if ($rows[$cell]['reviewed'] && ! ResultMarksService::reviewEnabled()) {
                return $this->refuse("The reviewer's marks can't be saved yet: run the migration 2026_12_01_000001_add_review_marks_to_coe_evaluation_marks_table.");
            }
            // A faculty-evaluated paper: reviewed only once its faculty approved it.
            if ($rows[$cell]['reviewed'] && ! $rows[$cell]['sent'] && ! ($rows[$cell]['mark']?->awaitsReview())) {
                $errors[$cell] = "{$rows[$cell]['code']}: the faculty have not approved this mark yet. Review it once they approve it on Result Entry.";

                continue;
            }
            if (array_key_exists($student, $marks[$key] ?? [])) {
                $raw = trim((string) $marks[$key][$student]);
                if ($raw !== '' && (! preg_match('/^\d+(\.\d{1,2})?$/', $raw) || (float) $raw > $max)) {
                    $errors[$cell] = 'Enter marks from 0 to '.ResultMarksService::number($max).' (up to 2 decimals).';

                    continue;
                }
                $change['marks'] = $raw === '' ? null : (float) $raw;
            }
            if (array_key_exists($student, $remarks[$key] ?? [])) {
                $note = trim((string) $remarks[$key][$student]);
                if (mb_strlen($note) > self::REMARKS_MAX) {
                    $errors[$cell] = 'Remarks can be at most '.self::REMARKS_MAX.' characters.';

                    continue;
                }
                $change['remarks'] = $note === '' ? null : $note;
            }
            $changes[$cell] = $change;
        }
        if ($errors) {
            return ['saved' => 0, 'sent' => 0, 'errors' => $errors];
        }

        // "key|student" as $cells spells it (the student as an int: "07" is 7).
        $sendCells = [];
        foreach ($send as $cell) {
            [$key, $student] = explode('|', (string) $cell, 2);
            $sendCells[$key.'|'.(int) $student] = true;
        }
        $userId = $user->user_id;
        try {
            $result = DB::transaction(function () use ($cells, $changes, $sendCells, $all, $rows, $userId) {
                $saved = 0;
                $sentCells = [];
                $sent = 0;
                $errors = [];
                $now = now();
                foreach ($cells as $cell => [$key, $student]) {
                    $col = $all[$key]['col'];
                    $mark = EvaluationMark::where('examination_drive_id', $col['drive_id'])
                        ->where('subject_master_pk', $col['subject_pk'])
                        ->where('component_master_pk', $col['component_pk'])
                        ->where('student_master_pk', $student)
                        ->lockForUpdate()->first();
                    if ($mark?->isApproved()) {
                        if (($changes[$cell] ?? []) !== [] || isset($sendCells[$cell])) {
                            $errors[$cell] = "{$rows[$cell]['code']} is already sent to COE and cannot be changed.";
                        }

                        continue;
                    }

                    $change = $changes[$cell] ?? [];
                    $reviewed = $rows[$cell]['reviewed'];
                    // A reviewed paper: the TI's own marks / remarks (review_*); never the faculty's.
                    [$marksField, $notesField] = $reviewed ? ['review_marks', 'review_remarks'] : ['marks', 'remarks'];
                    $value = array_key_exists('marks', $change) ? $change['marks'] : $mark?->{$marksField};
                    $note = array_key_exists('remarks', $change) ? $change['remarks'] : $mark?->{$notesField};
                    if ($reviewed && ! $mark?->awaitsReview()) {
                        // Re-checked under the lock: the faculty's approval is what opens the review.
                        $errors[$cell] = "{$rows[$cell]['code']}: the faculty have not approved this mark yet.";

                        continue;
                    }
                    if ($reviewed && $change !== []) {
                        // The faculty's row: only the TI's review_marks / review_remarks change;
                        // the faculty's marks and remarks are never touched.
                        $mark->fill(['review_marks' => $value, 'review_remarks' => $note, 'modified_by' => $userId, 'modified_date' => $now]);
                        if ($mark->isDirty()) {
                            $mark->save();
                            $saved++;
                        }
                    } elseif ($change !== [] && ($mark === null || $mark->marks !== $value || $mark->remarks !== $note)) {
                        if ($value === null && $note === null) {
                            // Nothing left on the cell: no row.
                            $mark?->delete();
                            $mark = null;
                        } else {
                            $mark ??= new EvaluationMark([
                                'examination_drive_id' => $col['drive_id'],
                                'subject_master_pk' => $col['subject_pk'],
                                'component_master_pk' => $col['component_pk'],
                                'student_master_pk' => $student,
                                'created_by' => $userId,
                                'created_date' => $now,
                            ]);
                            $mark->fill([
                                'marks' => $value,
                                'is_absent' => false,
                                'remarks' => $note,
                                // Not a faculty's mark: the Training Section's (created_by / modified_by).
                                'evaluated_by_faculty_pk' => null,
                                'modified_by' => $userId,
                                'modified_date' => $now,
                            ])->save();
                        }
                        $saved++;
                    }

                    if (isset($sendCells[$cell])) {
                        $code = $rows[$cell]['code'];
                        if (! $rows[$cell]['faculty_ready']) {
                            $errors[$cell] = "{$code}: the faculty marks are not all approved yet (".self::facultyWaiting($rows[$cell]).'). Send to COE once the faculty approve them on Result Entry.';
                        } elseif ($mark?->{$marksField} === null && ! ($reviewed && $mark?->is_absent)) {
                            $errors[$cell] = "{$code}: enter the Director's overall marks before sending to COE.";
                        } elseif (trim((string) $mark->{$notesField}) === '') {
                            $errors[$cell] = "{$code}: enter the Director's overall remarks before sending to COE.";
                        } else {
                            $mark->forceFill([
                                'status' => EvaluationMark::STATUS_APPROVED,
                                'approved_by' => $userId,
                                'approved_at' => $now,
                                'modified_by' => $userId,
                                'modified_date' => $now,
                            ])->save();
                            $sent++;
                            $sentCells[$key][] = $student;
                        }
                    }
                }
                if ($errors) {
                    // Rolls the saves back too: all or nothing.
                    throw new ResultMarksException(json_encode($errors));
                }

                return ['saved' => $saved, 'sent' => $sent, 'errors' => [], 'sentCells' => $sentCells];
            });
            $this->notifySent($user, $all, $result['sentCells']);
            unset($result['sentCells']);

            return $result;
        } catch (ResultMarksException $e) {
            $errors = (array) json_decode($e->getMessage(), true);

            return ['saved' => 0, 'sent' => 0, 'errors' => $errors, 'message' => reset($errors)];
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                return $this->refuse('Someone else saved this assessment just now. Reload the page and try again.');
            }
            throw $e;
        }
    }

    private function refuse(string $message): array
    {
        return ['saved' => 0, 'sent' => 0, 'errors' => ['_' => $message]];
    }

    /* ───────────── "Ready for Director assessment" bell ───────────── */

    /**
     * Tell the Training Section (holders of coe_evaluation_marks) a subject is ready for the
     * Director's assessment: its Director column is open (drive Active + CC-approved, exam
     * over) and mapped OTs, not yet sent, have **every faculty mark approved** (tester: the TI
     * "should receive notification once faculty provide marks and ready for evaluation").
     *
     * Without `$students` (the daily coe:notify-marks-entry-ready, CC approval): once per
     * subject (Director component map) per user, so running it again is harmless. With
     * `$students` (a faculty Approve just locked their marks, ResultMarksService::saveEntries()):
     * those of them now ready, every time, so each faculty's Approve that completes OTs is told.
     *
     * @param  list<int>|null  $students
     * @return array{subjects:int, notified:int}
     */
    public function notifyReady(?int $driveId = null, bool $dryRun = false, ?array $students = null): array
    {
        $only = $students === null ? null : array_flip($students);
        $ready = [];
        foreach ($this->columns() as $key => $c) {
            if ($driveId !== null && $c['col']['drive_id'] !== $driveId) {
                continue;
            }
            $rows = $this->rows([$key => $c]);
            $open = count(array_filter($rows, fn ($r) => ! $r['sent'] && $r['faculty_ready']
                && ($only === null || isset($only[$r['student']]))));
            if ($open > 0) {
                $ready[(int) $c['map']->id] = ['col' => $c['col'], 'ots' => $open];
            }
        }
        if ($ready === []) {
            return ['subjects' => 0, 'notified' => 0];
        }

        $users = $this->trainingSection();
        $already = $only !== null ? [] : DB::table('notifications')->where('type', self::READY_TYPE)->where('module_name', self::READY_MODULE)
            ->whereIn('reference_pk', array_keys($ready))->get(['reference_pk', 'receiver_user_id'])
            ->mapWithKeys(fn ($n) => [$n->reference_pk.'|'.$n->receiver_user_id => true])->all();

        $notified = 0;
        foreach ($ready as $mapId => $r) {
            $to = array_values(array_filter($users, fn ($id) => ! isset($already[$mapId.'|'.$id])));
            if ($to === []) {
                continue;
            }
            $notified += count($to);
            if ($dryRun) {
                continue;
            }
            $col = $r['col'];
            try {
                app(NotificationService::class)->createMultiple(
                    $to, self::READY_TYPE, self::READY_MODULE, $mapId, 'Director Assessment Ready',
                    "The faculty marks are in: Director assessment is ready for {$col['subject']} ({$col['drive']}, {$col['course']}): "
                    .ResultMarksService::otCount($r['ots'])." to assess. Enter the Director's marks and remarks on Evaluation & Marks and send them to COE."
                );
            } catch (\Throwable $e) {
                Log::error('COE Director assessment ready notification failed', ['map' => $mapId, 'error' => $e->getMessage()]);
            }
        }

        return ['subjects' => count($ready), 'notified' => $notified];
    }

    /**
     * After Send to COE: one bell to every COE user (who sent what, how many OTs; opens Result
     * Compilation) and one to each OT with a login ("your Director assessment has been given";
     * no score), as a faculty Approve does. Failures are logged, never undo the send.
     *
     * @param  array<string, array<int>>  $sent  column key => student pks just sent
     */
    private function notifySent(User $user, array $all, array $sent): void
    {
        if ($sent === []) {
            return;
        }
        try {
            $service = app(NotificationService::class);
            $parts = [];
            $hasLogin = array_flip(DB::table('user_credentials')->where('user_category', 'S')
                ->whereIn('user_id', array_merge(...array_values($sent)))->pluck('user_id')->map(fn ($id) => (int) $id)->all());
            foreach ($sent as $key => $students) {
                $col = $all[$key]['col'];
                $parts[] = "{$col['subject']} — {$col['component']} ({$col['drive']}, {$col['course']}): ".ResultMarksService::otCount(count($students));
                $ots = array_values(array_filter($students, fn ($pk) => isset($hasLogin[$pk])));
                if ($ots) {
                    $service->createMultiple($ots, ResultMarksService::MARKS_GIVEN_TYPE, 'COE', (int) $col['drive_id'], 'Marks Given',
                        "Your Director assessment for {$col['subject']} ({$col['drive']}) has been given by the Training Section.");
                }
            }
            // Every COE user, the sender too if they are one: the bell is COE's record that
            // the Director assessment arrived.
            $coe = $this->results->coeUsers();
            if ($coe) {
                $by = trim((string) ($user->name ?? $user->user_name ?? '')) ?: self::EVALUATOR;
                $service->createMultiple($coe, ResultMarksService::MARKS_GIVEN_TYPE, ResultMarksService::COE_APPROVED_PAPER_MODULE,
                    (int) $all[array_key_first($sent)]['col']['map_id'], 'Director Assessment Sent to COE',
                    "{$by} (Training Section) sent the Director assessment for ".implode('; ', $parts).'.');
            }
        } catch (\Throwable $e) {
            Log::error('COE Director assessment sent notification failed', ['error' => $e->getMessage()]);
        }
    }

    /** Login ids (user_credentials.user_id) holding coe_evaluation_marks, by role or directly. */
    public function trainingSection(): array
    {
        if (! Permission::where('name', self::PERMISSION)->where('guard_name', 'web')->exists()) {
            return [];
        }

        return User::permission(self::PERMISSION)->pluck('user_id')
            ->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
    }
}
