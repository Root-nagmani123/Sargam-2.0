<?php

namespace App\Services\COE;

use App\Models\COE\Marksheet;
use App\Models\COE\SignatureMaster;
use App\Models\ExaminationDrive;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * COE → Document Management: Marksheet Generation and Verified Marksheet.
 *
 * The flow:
 *   1. Merit & Ranking ranks an OT on an examination drive (every mark of the drive
 *      approved; moderation is not required) with a Pass / Fail (ResultMarksService::meritSheets(),
 *      drive-wise since 2026-11-27), decided by the fixed passing rule
 *      (ResultMarksService::passingPercent). A row with no result is skipped.
 *   2. Their marksheet for that drive is Generated: a coe_marksheets row (drive + OT)
 *      with its number, MS/<course short name>/<year>/<serial>, the serial running on
 *      per course across its drives, the first time it is listed.
 *   3. It is signed one by one with Verify (verify()), in order: the UDC first,
 *      then the AAO once the UDC has, then the COE once the AAO has, which
 *      publishes it. Only a person assigned in Signature Master signs, with their
 *      own Active row's image (several UDCs: each their own; roles don't count). Publishing freezes the marksheet in `snapshot`;
 *      a published marksheet is never recomputed.
 *   4. Verified Marksheet lists the published ones.
 *
 * A drive marksheet sits on the tab of its drive (Active / Closed = Archived); a legacy
 * course-wise one (published before marksheets were per drive, no drive) on its course's.
 * Rows keep the keys the marksheet views read; `code` is the OT's student_master pk and
 * `sheet_key` the marksheet's sheet: the drive id, or "c<course pk>" for a legacy one.
 * The routes carry both.
 */
class MarksheetService
{
    /** Signature Master designation => the caption it signs under on the marksheet. */
    public const SIGNATORIES = [
        'UDC' => 'Prepared By',
        'AAO' => 'Compared By',
        'COE' => 'Controller of Examination',
    ];

    /**
     * Other Signature Master designation names that sign as one of SIGNATORIES
     * (upper case): the COE's signature is saved under "COE-Incharge", and rows
     * picked from the HR Designation Master carry the full names.
     */
    public const SIGNATORY_ALIASES = [
        'UPPER DIVISION CLERK' => 'UDC',
        'ASSISTANT ADMINISTRATIVE OFFICER' => 'AAO',
        // The 2024 / 2025 marksheets are "Compared By" an Assistant (2026-12-08).
        'ASSISTANT' => 'AAO',
        'COE-INCHARGE' => 'COE',
        // Staging: the COE (PREMKUMAR VR) is saved under his HR designation (2026-12-22).
        'DEPUTY DIRECTOR' => 'COE',
    ];

    /**
     * Printed marksheet layouts (views admin/coe/marksheet/templates/<key>), picked from the
     * course name by templateFor() (2026-12-08). `dummy` is the general layout every other
     * course keeps (subject / component wise), and what a marksheet published before the
     * templates prints, since its snapshot names no template.
     */
    public const TEMPLATES = [
        'fc' => 'Foundation Course',
        'phase1' => 'IAS Professional Course Phase-I',
        'phase2' => 'IAS Phase-II (final, cumulative)',
        'dummy' => 'General (subject / component wise)',
    ];

    /** Marksheet group of the Director Assessment drives (merit's B). */
    private const DIRECTOR_GROUP = 'Director Assessment';

    /** @var array<string, array<int, array<string, mixed>>> scope => meritSheets() */
    private array $sheetCache = [];

    /** @var array<int, ?array> course pk => directorOf() */
    private array $directorCache = [];

    /** @var array<string, list<array<string, mixed>>> */
    private array $rowCache = [];

    /** @var array<int, string> course pk => tab, for legacy course-wise marksheets */
    private array $scopeCache = [];

    /** @var array<int, string> drive id => tab */
    private array $driveScopeCache = [];

    public function __construct(private ResultMarksService $results)
    {
    }

    /** coe_marksheets is created by migration; until then marksheets are shown but neither numbered nor published. */
    public static function enabled(): bool
    {
        static $enabled;

        return $enabled ??= Schema::hasTable('coe_marksheets');
    }

    /** coe_marksheets.signed is added by a later migration; until then marksheets cannot be signed. */
    public static function signingEnabled(): bool
    {
        static $enabled;

        return $enabled ??= self::enabled() && Schema::hasColumn('coe_marksheets', 'signed');
    }

    /* ───────────── Listing ───────────── */

    /**
     * Every marksheet of the courses in $scope: Generated ones as Merit & Ranking
     * has them now, Published ones as they were published.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $scope): array
    {
        return $this->rowCache[$scope] ??= $this->build($scope);
    }

    /**
     * The marksheets of one sheet: a drive (its id) or a legacy course-wise one ("c<course pk>").
     *
     * @return list<array<string, mixed>>
     */
    public function sheetRows(string $sheetKey): array
    {
        if (! preg_match('/^c?\d+$/', $sheetKey)) {
            return [];
        }

        return array_values(array_filter(
            array_merge($this->rows('active'), $this->rows('archived')),
            fn ($m) => $m['sheet_key'] === $sheetKey
        ));
    }

    /** One marksheet by sheet key and student pk, or null. */
    public function find(string $sheetKey, string $code): ?array
    {
        foreach ($this->sheetRows($sheetKey) as $m) {
            if ($m['code'] === $code) {
                return $m;
            }
        }

        return null;
    }

    /**
     * The Course filter of a listing: course key => name / short name.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, array{name:string, short:string}>
     */
    public static function courses(array $rows): array
    {
        $courses = [];
        foreach ($rows as $row) {
            $courses[$row['course_key']] ??= ['name' => $row['course'], 'short' => $row['course_short']];
        }
        uasort($courses, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));

        return $courses;
    }

    /** @return list<array<string, mixed>> */
    private function build(string $scope): array
    {
        // Drive-wise: meritSheets() of $scope are the drives on this tab.
        $live = $this->sheets($scope);
        $courses = $this->courseDates(array_values(array_unique(array_column($live, 'course_pk'))));

        $candidates = [];
        foreach ($live as $sheet) {
            $template = self::templateFor($sheet['course'], $sheet['course_short']);
            // FC / Phase-I / Phase-II: the course's Director Assessment goes on its subject
            // drive's marksheet (TOTAL → Director's Assessment → GRAND TOTAL), so the Director
            // drive has none of its own while the course has a subject drive.
            $director = null;
            if ($template !== 'dummy') {
                if ($sheet['partB'] !== [] && $this->hasSubjectSheet($sheet['course_pk'])) {
                    continue;
                }
                if ($sheet['partB'] === []) {
                    $director = $this->directorOf($sheet['course_pk']);
                }
            }
            $layout = $this->layout($sheet);
            $info = $this->driveInfo($sheet['drives']);
            $rows = array_values(array_filter($sheet['rows'], fn ($r) => $r['result'] !== null));
            $students = array_map(fn ($r) => (int) $r['student'], $rows);
            $cadres = $this->cadres($students);
            $earlier = $template === 'phase2' ? $this->earlierParts($students) : [];
            foreach ($rows as $r) {
                $pk = (int) $r['student'];
                $ownDirector = null;
                if ($director !== null) {
                    // Their Director's Assessment is not final yet: the marksheet waits for it.
                    if ($director['all_waiting'] || isset($director['waiting'][$pk])) {
                        continue;
                    }
                    $ownDirector = $director['rows'][$pk] ?? null;
                }
                $candidates[] = array_replace(
                    $this->row($sheet, $info, $layout, $r),
                    $this->templateFields($template, $sheet, $r, $ownDirector, $cadres[$pk] ?? '', $courses[$sheet['course_pk']] ?? [], $earlier[$pk] ?? [])
                );
            }
        }

        if (! self::enabled()) {
            return array_map(fn ($row) => $row + ['number' => '-', 'generated_on' => '-', 'published' => false] + self::status(false, []), $candidates);
        }

        $this->generate($candidates);

        $records = Marksheet::query()
            ->where(function ($q) use ($candidates) {
                $q->whereIn('examination_drive_id', array_unique(array_map(fn ($r) => (int) $r['sheet_key'], $candidates)) ?: [0])
                    ->orWhere('status', Marksheet::STATUS_PUBLISHED);
            })
            ->get()
            ->keyBy(fn (Marksheet $m) => self::sheetKeyOf($m).'|'.$m->student_master_pk);

        $rows = [];
        foreach ($records as $record) {
            if ($record->isPublished() && $this->recordScope($record) === $scope && is_array($record->snapshot)) {
                $rows[] = $this->stamp($record->snapshot + ['sheet_key' => self::sheetKeyOf($record)], $record);
            }
        }
        foreach ($candidates as $row) {
            $record = $records[$row['sheet_key'].'|'.$row['code']] ?? null;
            if ($record && ! $record->isPublished()) {
                $rows[] = $this->stamp($row, $record);
            }
        }

        return $rows;
    }

    /**
     * A marksheet row with its record's number, date and status. `signatures` is
     * designation => Signature Master pk: those put on it so far, or as published.
     */
    /** A record's sheet: its drive id, or "c<course pk>" for a legacy course-wise marksheet. */
    public static function sheetKeyOf(Marksheet $record): string
    {
        return $record->examination_drive_id ? (string) $record->examination_drive_id : 'c'.$record->course_master_pk;
    }

    /** The tab a record is listed on: its drive's (Closed = Archived), else its course's. */
    private function recordScope(Marksheet $record): string
    {
        if (! $record->examination_drive_id) {
            return $this->scopeOf($record->course_master_pk);
        }

        return $this->driveScopeCache[$record->examination_drive_id] ??=
            ExaminationDrive::whereKey($record->examination_drive_id)->value('status') === ExaminationDrive::STATUS_CLOSED ? 'archived' : 'active';
    }

    private function stamp(array $row, Marksheet $record): array
    {
        $signed = $record->isPublished() || ! self::signingEnabled() ? [] : ($record->signed ?? []);

        return array_replace($row, [
            'number' => $record->marksheet_number,
            'generated_on' => optional($record->generated_at)->format('d M Y') ?? '-',
            // Under the Controller of Examinations' signature: the day the COE signed (= published).
            'published_on' => $record->isPublished() ? (optional($record->published_at)->format('l d F, Y') ?? '') : '',
            'published' => $record->isPublished(),
            ...self::status($record->isPublished(), array_keys($signed)),
        ], $record->isPublished() ? [] : [
            'signatures' => array_map(fn ($s) => (int) $s['signature'], $signed),
        ]);
    }

    /** Statuses of the Marksheet Status column and filter, in signing order. */
    public const STATUSES = ['Generated', 'Verified by UDC', 'Verified by AAO', 'Published'];

    /**
     * The Status column: Generated, then Verified by the highest signatory so far
     * (UDC, AAO), then Published once the COE signs. `state` is its badge style.
     *
     * @param  string[]  $signed  designations signed so far
     * @return array{status:string, state:string}
     */
    private static function status(bool $published, array $signed): array
    {
        if ($published) {
            return ['status' => 'Published', 'state' => 'published'];
        }
        foreach (['AAO', 'UDC'] as $designation) {
            if (in_array($designation, $signed, true)) {
                return ['status' => 'Verified by '.$designation, 'state' => 'pending'];
            }
        }

        return ['status' => 'Generated', 'state' => 'draft'];
    }

    /**
     * The marksheet's table as the view reads it: group (subject, or Director
     * Assessment) => components [label => max], and the column key behind each
     * label. Qualifying papers (ICT / Hindi) are not added to the Grand Total in
     * Merit & Ranking, so they are not on the marksheet either.
     *
     * @return array<string, array{components:array<string, float>, keys:array<string, string>}>
     */
    private function layout(array $sheet): array
    {
        $groups = [];
        $add = function (string $name, array $columns) use (&$groups) {
            if ($columns === []) {
                return;
            }
            $counts = array_count_values(array_column($columns, 'component'));
            foreach ($columns as $key => $col) {
                $label = $counts[$col['component']] > 1 ? $col['component'].' · '.$col['drive'] : $col['component'];
                $groups[$name]['components'][$label] = $col['max'];
                $groups[$name]['keys'][$label] = $key;
            }
        };
        foreach ($sheet['subjects'] as $s) {
            $add($s['name'], $s['columns']);
        }
        $add(self::DIRECTOR_GROUP, $sheet['partB']);

        return $groups;
    }

    /** Batch, term, type and name of the course's held drives, for the listing columns. */
    private function driveInfo(Collection $drives): array
    {
        $list = fn (callable $value) => $drives->map($value)->map(fn ($v) => trim((string) $v))->filter()->unique()->implode(', ');
        $sessions = $drives->pluck('academic_session')->map(fn ($v) => trim((string) $v))->filter()->unique()->values();

        return [
            'batch' => $sessions->isEmpty() ? '-' : $sessions->implode(', ').' Batch',
            'exam_term' => $list(fn ($d) => $d->term->term_name ?? '') ?: '-',
            'exam_type' => $list(fn ($d) => $d->examinationType->exam_type_name ?? '') ?: '-',
            'examination' => $list(fn ($d) => $d->drive_name) ?: '-',
            'year' => preg_match('/^\d{4}$/', (string) $sessions->first()) ? (int) $sessions->first() : (int) now()->year,
        ];
    }

    private function row(array $sheet, array $info, array $layout, array $r): array
    {
        $marks = [];
        foreach ($layout as $name => $group) {
            foreach ($group['keys'] as $label => $key) {
                $marks[$name][$label] = (float) ($r['marks'][$key] ?? 0);
            }
        }

        return [
            'code' => (string) $r['student'],
            'sheet_key' => (string) $sheet['drive_id'],
            'course_key' => (string) $sheet['course_pk'],
            'course' => $sheet['course'],
            'course_short' => $sheet['course_short'],
            'name' => $r['name'],
            'roll' => $r['roll'] ?: ($r['code'] ?: '-'),
            'service' => $r['service'] ?: '-',
            'rank' => $r['rank'],
            'grand' => $r['grand'],
            'result' => $r['result'],
            'marks' => $marks,
            'failed' => $this->failedParts($sheet, $layout, $r),
            'subjects' => array_map(fn ($g) => ['components' => $g['components']], $layout),
            'year' => $info['year'],
        ] + array_intersect_key($info, array_flip(['batch', 'exam_term', 'exam_type', 'examination']));
    }

    /**
     * What the OT did not qualify in, printed with "*" beside its marks (2026-12-30): the
     * components below the passing marks that made the result Fail (merit row `failed`), as the
     * templates print them. A subject counts as soon as one of its components is failed, even
     * when its total is above the passing marks. Marksheets published before have none.
     *
     * @return array{components:array<string, string[]>, subjects:string[], director:bool, qualifying:string[]}
     */
    private function failedParts(array $sheet, array $layout, array $r): array
    {
        $failed = $r['failed'] ?? [];
        $hit = fn (array $columns) => array_intersect(array_keys($columns), $failed) !== [];

        return [
            'components' => array_filter(array_map(fn ($g) => array_keys(array_intersect($g['keys'], $failed)), $layout)),
            'subjects' => array_values(array_column(array_filter($sheet['subjects'], fn ($s) => $hit($s['columns'])), 'name')),
            'director' => $hit($sheet['partB']),
            'qualifying' => array_keys(array_filter($sheet['qualifyingColumns'], $hit)),
        ];
    }

    /* ───────────── Templates (2026-12-08) ───────────── */

    /**
     * The printed layout of a course's marksheets, from its name (or short name):
     * "Foundation Course" / "FC-100" → fc, "Phase-I" → phase1, "Phase-II" → phase2, anything
     * else (Phase-III / IV / V, in-service programmes, …) → dummy. The full name decides; the
     * short name only when the full name names neither.
     */
    public static function templateFor(string $course, string $short = ''): string
    {
        foreach ([CourseParticipants::plainName($course), CourseParticipants::plainName($short)] as $name) {
            if (preg_match('/\bphase\s*[-–]?\s*(I{1,3}|IV|VI{0,3}|\d+)\b/i', $name, $m)) {
                return match (strtoupper($m[1])) {
                    'I', '1' => 'phase1',
                    'II', '2' => 'phase2',
                    default => 'dummy',
                };
            }
            if (preg_match('/foundation\s+course|\bFC\s*-?\s*\d+/i', $name)) {
                return 'fc';
            }
        }

        return 'dummy';
    }

    /** The view of a marksheet row's template; an unknown or missing one (older snapshots) is dummy. */
    public static function templateView(array $m): string
    {
        $template = (string) ($m['template'] ?? 'dummy');

        return 'admin.coe.marksheet.templates.'.(isset(self::TEMPLATES[$template]) ? $template : 'dummy');
    }

    /**
     * The designation printed under a signature: Controller of Examinations for the COE, else
     * the Signature Master designation in words ("Upper Division Clerk", "Assistant").
     */
    public static function signedAsLabel(?SignatureMaster $signature, string $as): string
    {
        $words = ['UDC' => 'Upper Division Clerk', 'AAO' => 'Assistant Administrative Officer', 'COE' => 'Controller of Examinations'];
        $name = strtoupper(trim((string) $signature?->designation_name));
        if ($as === 'COE' || $name === '' || isset($words[$name])) {
            return $words[$as];
        }

        return ucwords(strtolower($name));
    }

    /** Merit sheets of $scope, read once per service. */
    private function sheets(string $scope): array
    {
        return $this->sheetCache[$scope] ??= $this->results->meritSheets($scope);
    }

    /** Merit sheets of both tabs, keyed by drive id: a course's drives may sit on both. */
    private function allSheets(): array
    {
        return $this->sheets('active') + $this->sheets('archived');
    }

    /** Whether the course has a held drive that is not a Director Assessment one. */
    private function hasSubjectSheet(int $coursePk): bool
    {
        foreach ($this->allSheets() as $sheet) {
            if ($sheet['course_pk'] === $coursePk && $sheet['partB'] === []) {
                return true;
            }
        }

        return false;
    }

    /**
     * The course's Director's Assessment per OT, for its subject drive's marksheet, or null when
     * it has no Director Assessment drive. rows: student pk => max / obtained / pass (summed over
     * its Director drives); waiting: OTs who sit one but are not ranked on it yet; all_waiting:
     * an Active Director drive whose assessment is not open yet (nobody's is final).
     */
    private function directorOf(int $coursePk): ?array
    {
        if (array_key_exists($coursePk, $this->directorCache)) {
            return $this->directorCache[$coursePk];
        }
        $out = ['rows' => [], 'waiting' => [], 'all_waiting' => false];
        $held = [];
        foreach ($this->allSheets() as $driveId => $sheet) {
            if ($sheet['course_pk'] !== $coursePk || $sheet['partB'] === []) {
                continue;
            }
            $held[] = (int) $driveId;
            foreach ($sheet['rows'] as $r) {
                $pk = (int) $r['student'];
                if ($r['result'] === null) {
                    $out['waiting'][$pk] = true;

                    continue;
                }
                $row = $out['rows'][$pk] ?? ['max' => 0.0, 'obtained' => 0.0, 'pass' => true];
                $out['rows'][$pk] = [
                    'max' => $row['max'] + (float) $sheet['maxB'],
                    'obtained' => round($row['obtained'] + (float) $r['director'], 2),
                    'pass' => $row['pass'] && $r['result'] === 'Pass',
                ];
            }
            foreach ($sheet['blocked'] as $b) {
                $out['waiting'][(int) $b['student']] = true;
            }
        }
        // A Director drive still running (no assessment held yet) holds every marksheet back.
        $out['all_waiting'] = ReexamService::excludeFrom(ExaminationDrive::where('course_master_pk', $coursePk)
            ->where('status', ExaminationDrive::STATUS_ACTIVE)
            ->whereHas('examinationType', fn ($q) => $q->where('exam_type_name', 'like', '%director%'))
            ->whereNotIn('id', $held ?: [0]))
            ->exists();

        return $this->directorCache[$coursePk] = ($held === [] && ! $out['all_waiting'] ? null : $out);
    }

    /**
     * What the FC / Phase-I / Phase-II templates print, added to the marksheet row (and frozen in
     * its snapshot on publish): the template, cadre, course dates, and the summary table, subject
     * totals → TOTAL → Director's Assessment → GRAND TOTAL, then the qualifying papers (not
     * totalled; null obtained = NA). With the course's Director's Assessment folded in, the Grand
     * Total adds it and the result is Pass only when both are.
     */
    private function templateFields(string $template, array $sheet, array $r, ?array $director, string $cadre, array $dates, array $earlier): array
    {
        $subjects = [];
        foreach ($sheet['subjects'] as $key => $s) {
            $subjects[] = ['name' => $s['name'], 'max' => (float) $s['max'], 'obtained' => (float) ($r['subjects'][$key] ?? 0)];
        }
        $totalMax = (float) array_sum(array_column($subjects, 'max'));
        // A Director drive printed on its own (dummy course, or a course without a subject drive).
        $director ??= $sheet['partB'] !== [] ? ['max' => (float) $sheet['maxB'], 'obtained' => (float) $r['director'], 'pass' => $r['result'] === 'Pass'] : null;
        $ownDirector = $sheet['partB'] !== [];
        $qualifying = [];
        foreach (array_keys(ResultMarksService::QUALIFYING) as $paper) {
            $max = $sheet['qualifying'][$paper] ?? null;
            $qualifying[$paper] = ['max' => $max, 'obtained' => $max === null ? null : ($r['qualifying'][$paper] ?? null)];
        }
        $total = (float) $r['total_a'];
        $grand = round($total + ($director['obtained'] ?? 0), 2);

        return [
            'template' => $template,
            'cadre' => $cadre !== '' ? $cadre : '-',
            // "Note: Pass marks 50% in each subject." (the OT's service percentage, ResultMarksService::passingPercent()).
            'pass_percent' => (float) ($r['passing_percent'] ?? 50),
            'course_from' => $dates['from'] ?? null,
            'course_to' => $dates['to'] ?? null,
            'summary' => [
                'subjects' => $subjects,
                'total' => ['max' => $totalMax, 'obtained' => $total],
                'director' => $director === null ? null : ['max' => $director['max'], 'obtained' => $director['obtained']],
                'grand' => ['max' => $totalMax + ($director['max'] ?? 0), 'obtained' => $grand],
                'qualifying' => $qualifying,
            ],
            // Phase-II: the OT's published FC and Phase-I marksheets (final exam total + Academy Assessment).
            'earlier' => $earlier,
        ] + ($director !== null && ! $ownDirector ? [
            'grand' => $grand,
            'result' => $r['result'] === 'Pass' && $director['pass'] ? 'Pass' : 'Fail',
            'failed' => ['director' => ! $director['pass']] + $this->failedParts($sheet, [], $r),
        ] : []);
    }

    /** Course start / end (Y-m-d) by course pk; course_master.start_year holds the start date. */
    private function courseDates(array $coursePks): array
    {
        if ($coursePks === []) {
            return [];
        }
        $date = fn ($v) => $v && strtotime((string) $v) ? date('Y-m-d', strtotime((string) $v)) : null;

        return DB::table('course_master')->whereIn('pk', $coursePks)->get(['pk', 'start_year', 'end_date'])
            ->mapWithKeys(fn ($c) => [(int) $c->pk => ['from' => $date($c->start_year), 'to' => $date($c->end_date)]])
            ->all();
    }

    /** Cadre name by student pk. */
    private function cadres(array $students): array
    {
        if ($students === []) {
            return [];
        }

        return DB::table('student_master as s')
            ->leftJoin('cadre_master as c', 'c.pk', '=', 's.cadre_master_pk')
            ->whereIn('s.pk', $students)
            ->pluck('c.cadre_name', 's.pk')
            ->map(fn ($v) => trim((string) $v))
            ->mapWithKeys(fn ($v, $pk) => [(int) $pk => $v])
            ->all();
    }

    /**
     * Phase-II: each OT's latest published FC and Phase-I marksheets, by student pk => template
     * => course, final (the TOTAL row) and assessment (Director's Assessment, or null). Only
     * marksheets published with a template carry a summary; older ones give nothing.
     */
    private function earlierParts(array $students): array
    {
        if ($students === [] || ! self::enabled()) {
            return [];
        }
        $out = [];
        Marksheet::where('status', Marksheet::STATUS_PUBLISHED)->whereIn('student_master_pk', $students)
            ->orderBy('published_at')->orderBy('pk')->get()
            ->each(function (Marksheet $m) use (&$out) {
                $snap = is_array($m->snapshot) ? $m->snapshot : [];
                $template = $snap['template'] ?? null;
                if (! in_array($template, ['fc', 'phase1'], true) || ! isset($snap['summary']['total'])) {
                    return;
                }
                $out[(int) $m->student_master_pk][$template] = [
                    'course' => (string) ($snap['course'] ?? ''),
                    'final' => $snap['summary']['total'],
                    'assessment' => $snap['summary']['director'] ?? null,
                    // "*" on Phase-II: a subject / the Director's Assessment not qualified there.
                    'failed' => [
                        'final' => ($snap['failed']['subjects'] ?? []) !== [],
                        'assessment' => (bool) ($snap['failed']['director'] ?? false),
                    ],
                ];
            });

        return $out;
    }

    /** Legacy course-wise marksheets: Active while the course has an Active drive, else Archived. */
    private function scopeOf(int $coursePk): string
    {
        // Main drives only, as ResultMarksService::scopeDrives() (re-exams left out).
        return $this->scopeCache[$coursePk] ??= ReexamService::excludeFrom(ExaminationDrive::where('course_master_pk', $coursePk)
            ->where('status', ExaminationDrive::STATUS_ACTIVE)
            ->whereHas('componentMaps'))
            ->exists() ? 'active' : 'archived';
    }

    /* ───────────── Generation ───────────── */

    /**
     * Number the marksheets not generated yet, drive by drive in merit order. The
     * serial runs on per course, across its drives (agreed 2026-11-27), so numbers stay
     * unique. Two people opening the page at once may both try: the unique keys turn the
     * second away and the page shows the first.
     *
     * @param  list<array<string, mixed>>  $candidates
     */
    private function generate(array $candidates): void
    {
        $byDrive = [];
        foreach ($candidates as $row) {
            $byDrive[$row['sheet_key']][] = $row;
        }

        foreach ($byDrive as $driveKey => $rows) {
            $driveId = (int) $driveKey;
            $coursePk = (int) $rows[0]['course_key'];
            $have = Marksheet::where('examination_drive_id', $driveId)->pluck('student_master_pk')->map(fn ($pk) => (int) $pk)->all();
            $new = array_values(array_filter($rows, fn ($r) => ! in_array((int) $r['code'], $have, true)));
            if ($new === []) {
                continue;
            }

            try {
                DB::transaction(function () use ($coursePk, $driveId, $new) {
                    $serial = (int) Marksheet::where('course_master_pk', $coursePk)->lockForUpdate()->max('serial');
                    $now = now();
                    $userId = auth()->user()?->user_id;
                    foreach ($new as $row) {
                        $serial++;
                        Marksheet::create([
                            'course_master_pk' => $coursePk,
                            'examination_drive_id' => $driveId,
                            'student_master_pk' => (int) $row['code'],
                            'serial' => $serial,
                            'marksheet_number' => $this->number($row, $serial),
                            'generated_at' => $now,
                            'created_by' => $userId,
                            'created_date' => $now,
                        ]);
                    }
                });
            } catch (QueryException $e) {
                if (($e->errorInfo[1] ?? null) !== 1062) {
                    throw $e;
                }
            }
        }
    }

    /** MS/FC101/2026/0001: course short name (letters and digits), batch year, serial. */
    private function number(array $row, int $serial): string
    {
        $course = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $row['course_short']) ?: 'C'.$row['course_key'], 0, 20));

        return sprintf('MS/%s/%d/%04d', $course, $row['year'], $serial);
    }

    /* ───────────── Signatures ───────────── */

    /**
     * Active Signature Master rows of the three signatories (their own name or an
     * alias, e.g. "COE-Incharge"). Group them with signatoryOf(), not designation_name.
     */
    public function activeSignatures(): Collection
    {
        return SignatureMaster::query()
            ->where('active_inactive', 1)
            ->whereIn('designation_name', array_merge(array_keys(self::SIGNATORIES), array_keys(self::SIGNATORY_ALIASES)))
            ->orderBy('pk')
            ->get();
    }

    /** The signatory (UDC / AAO / COE) a Signature Master designation signs as, or null. */
    public static function signatoryOf(?string $designation): ?string
    {
        $name = strtoupper(trim((string) $designation));
        if (isset(self::SIGNATORIES[$name])) {
            return $name;
        }

        return self::SIGNATORY_ALIASES[$name] ?? null;
    }

    /** Every Signature Master designation name that signs as $signatory (its own and its aliases). */
    public static function designationNamesOf(string $signatory): array
    {
        return array_merge([$signatory], array_keys(array_filter(self::SIGNATORY_ALIASES, fn ($as) => $as === $signatory)));
    }

    /** The employee_master pk a staff login stands for (user_credentials.user_id), or null for an OT login. */
    public static function employeePkOf(User $user): ?int
    {
        if (strtoupper(trim((string) $user->user_category)) === 'S' || ! $user->user_id) {
            return null;
        }

        return (int) $user->user_id;
    }

    /**
     * The Signature Master row $user signs marksheets with (2026-12-04): an Active row of a
     * signatory designation (UDC / AAO / COE or an alias) assigned to them, i.e. whose
     * employee_master_pk is their employee. Several: the highest signatory (COE > AAO > UDC),
     * then the newest row. Null: not assigned, so they sign nothing. Roles do not count, and
     * Super Admin signs only when assigned like anyone else.
     */
    public static function signatureOfUser(User $user): ?SignatureMaster
    {
        $employee = self::employeePkOf($user);
        if ($employee === null || ! SignatureMaster::hasPersonColumn()) {
            return null;
        }
        $rank = array_flip(array_keys(self::SIGNATORIES));

        return SignatureMaster::query()
            ->where('active_inactive', 1)
            ->where('employee_master_pk', $employee)
            ->whereIn('designation_name', array_merge(array_keys(self::SIGNATORIES), array_keys(self::SIGNATORY_ALIASES)))
            ->orderByDesc('pk')
            ->get()
            ->filter(fn (SignatureMaster $s) => self::signatoryOf($s->designation_name) !== null)
            ->sortByDesc(fn (SignatureMaster $s) => $rank[self::signatoryOf($s->designation_name)])
            ->first();
    }

    /** Why $signature cannot be put on a marksheet, or null: its image must be on the disk. */
    public function signatureProblem(SignatureMaster $signature): ?string
    {
        return Storage::disk(SignatureMaster::DISK)->exists((string) $signature->signature_path)
            ? null
            : 'Your signature image is missing in Signature Master. Upload it again before verifying.';
    }

    /** Refusal for a login with no signature of its own in Signature Master. */
    public const NOT_ASSIGNED = 'Only the person assigned in Signature Master (UDC, AAO or COE) can verify marksheets, with their own signature.';

    /**
     * The signatures a marksheet prints, keyed by designation: the ones put on it
     * (still existing; on a published marksheet a deleted one falls back to the
     * current Active signature of its designation). A place not signed yet is blank.
     */
    public function signaturesFor(array $m): Collection
    {
        $put = $m['signatures'] ?? [];
        $kept = SignatureMaster::whereIn('pk', array_values($put) ?: [0])->get()->keyBy('pk');
        $current = $m['published'] ? $this->activeSignatures()->keyBy(fn (SignatureMaster $s) => self::signatoryOf($s->designation_name)) : collect();

        $out = collect();
        foreach (array_keys(self::SIGNATORIES) as $designation) {
            $sig = isset($put[$designation]) ? ($kept->get($put[$designation]) ?? $current->get($designation)) : null;
            if ($sig) {
                $out->put($designation, $sig);
            }
        }

        return $out;
    }

    /**
     * The designation (UDC / AAO / COE) $user signs as: that of their own Active row in
     * Signature Master (signatureOfUser()). Null when none is assigned to them.
     */
    public static function signerRole(User $user): ?string
    {
        return self::signatoryOf(self::signatureOfUser($user)?->designation_name);
    }

    /** Bell type / modules of "ready for your verification" (config/notifications.php). */
    public const NOTIFY_TYPE = 'coe_marksheet';
    public const NOTIFY_MODULE = 'MarksheetVerify';
    public const NOTIFY_MODULE_REEXAM = 'MarksheetVerifyReexam';
    public const NOTIFY_MODULE_OT = 'MyMarksheet';

    /**
     * After the UDC (or the AAO) signs marksheets, tell the next signer that they are ready for
     * their verification. Recipients: the logins of the people assigned that designation in
     * Signature Master (Active rows, 2026-12-04; was everyone with the role) whose signerRole() is
     * it (so someone assigned AAO and COE, signing as COE, gets the COE bell only), never the
     * signer. Sent after the commit; a failure is logged and never blocks the verify.
     *
     * @param  array<int, array>  $rows  the marksheet rows just signed (name, course, examination)
     */
    public function notifyNextSigner(User $user, string $as, array $rows, int $referencePk, bool $reexam = false): void
    {
        // The COE's signature publishes: the OTs are told instead.
        if ($as === 'COE') {
            $this->notifyPublished($user, $rows, $referencePk, $reexam);

            return;
        }
        $order = array_keys(self::SIGNATORIES);
        $next = $order[array_search($as, $order, true) + 1] ?? null;
        if ($next === null || $rows === [] || ! SignatureMaster::hasPersonColumn()) {
            return;
        }
        try {
            $employees = SignatureMaster::query()->where('active_inactive', 1)
                ->whereIn('designation_name', self::designationNamesOf($next))
                ->whereNotNull('employee_master_pk')->pluck('employee_master_pk')->map(fn ($pk) => (int) $pk)->unique()->all();
            if ($employees === []) {
                return;
            }
            $to = User::query()->whereIn('user_id', $employees)
                ->where(fn ($q) => $q->whereNull('user_category')->orWhere('user_category', '<>', 'S'))
                ->get()
                ->filter(fn (User $u) => self::signerRole($u) === $next && (int) $u->user_id !== (int) $user->user_id)
                ->map(fn (User $u) => (int) $u->user_id)->filter()->unique()->values()->all();
            if ($to === []) {
                return;
            }

            $plain = fn ($v) => CourseParticipants::plainName((string) $v);
            $first = reset($rows);
            // An OT without a name on record is named by roll number.
            $names = array_values(array_filter(array_map(fn ($r) => $plain($r['name'] ?? '') ?: trim((string) ($r['roll'] ?? '')), array_values($rows))));
            $shown = implode(', ', array_slice($names, 0, 5)).(count($names) > 5 ? ' +'.(count($names) - 5).' more' : '');
            $n = count($rows);
            $what = ($n === 1 ? '1 ' : "{$n} ").($reexam ? 're-exam ' : '').($n === 1 ? 'marksheet' : 'marksheets');
            $by = trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: ($user->user_name ?? 'The '.$as);
            $of = $plain($first['examination'] ?? '-').' ('.$plain($first['course'] ?? '').')';

            app(\App\Services\NotificationService::class)->createMultiple(
                $to, self::NOTIFY_TYPE, $reexam ? self::NOTIFY_MODULE_REEXAM : self::NOTIFY_MODULE, $referencePk,
                "Marksheets Ready for {$next} Verification",
                "{$by} ({$as}) verified {$what} of {$of}".($shown === '' ? '' : ": {$shown}").'. Ready for your verification.',
                (int) $user->user_id
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('COE marksheet ready notification failed', ['as' => $as, 'error' => $e->getMessage()]);
        }
    }

    /**
     * The COE published these marksheets: each OT with a login (user_credentials category S,
     * user_id = student_master.pk) gets "Marksheet Published", opening My Marksheet. No marks in
     * the message. Failures logged, never block the publish.
     *
     * @param  array<int, array>  $rows  the marksheet rows just published (code, course, examination)
     */
    public function notifyPublished(User $user, array $rows, int $referencePk, bool $reexam = false): void
    {
        if ($rows === []) {
            return;
        }
        try {
            $codes = array_map(fn ($r) => (int) $r['code'], array_values($rows));
            $hasLogin = array_flip(DB::table('user_credentials')->where('user_category', 'S')
                ->whereIn('user_id', $codes)->pluck('user_id')->map(fn ($id) => (int) $id)->all());
            $to = array_values(array_filter(array_unique($codes), fn ($pk) => isset($hasLogin[$pk])));
            if ($to === []) {
                return;
            }
            $plain = fn ($v) => CourseParticipants::plainName((string) $v);
            $first = reset($rows);
            $of = $plain($first['examination'] ?? '-').' ('.$plain($first['course'] ?? '').')';

            app(\App\Services\NotificationService::class)->createMultiple(
                $to, self::NOTIFY_TYPE, self::NOTIFY_MODULE_OT, $referencePk, 'Marksheet Published',
                'Your '.($reexam ? 're-exam ' : '')."marksheet for {$of} has been published. Open My Marksheet to view or download it.",
                (int) $user->user_id
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('COE marksheet published notification failed', ['error' => $e->getMessage()]);
        }
    }

    /** The designation that signs before $designation (the AAO after the UDC, the COE after the AAO), or null for the UDC. */
    public static function signsBefore(string $designation): ?string
    {
        $order = array_keys(self::SIGNATORIES);

        return $order[array_search($designation, $order, true) - 1] ?? null;
    }

    /* ───────────── Verify & Publish ───────────── */

    /**
     * Verify the sheet's (drive's) marksheets of these OTs (student pks) as $user: put their
     * designation's signature on each. The order is fixed: the AAO only after the
     * UDC, the COE only after the AAO; the COE's signature publishes the marksheet
     * and needs all three Active in Signature Master. All or nothing; a published
     * marksheet, or one already signed by this designation, is skipped.
     *
     * @param  string[]  $codes
     * @return array{as:?string, signed:int, published:int, error:?string}
     */
    public function verify(User $user, string $sheetKey, array $codes): array
    {
        $fail = fn (string $error, ?string $as = null) => ['as' => $as, 'signed' => 0, 'published' => 0, 'error' => $error];

        $signature = self::signatureOfUser($user);
        $as = self::signatoryOf($signature?->designation_name);
        if ($as === null) {
            return $fail(self::NOT_ASSIGNED);
        }
        if (! self::signingEnabled()) {
            return $fail('Marksheets cannot be signed yet: run the coe_marksheets migrations.', $as);
        }

        $rows = collect($this->sheetRows($sheetKey))->keyBy('code');
        // A legacy course-wise sheet is published already: nothing left to sign there.
        $driveId = ctype_digit($sheetKey) ? (int) $sheetKey : 0;
        foreach ($codes as $code) {
            if (! $rows->has($code)) {
                return $fail('Some of these marksheets are no longer listed. Reload the page.', $as);
            }
        }

        // UDC → AAO → COE: the one before must have signed first.
        $before = self::signsBefore($as);
        $records = Marksheet::where('examination_drive_id', $driveId)->whereIn('student_master_pk', array_map('intval', $codes))
            ->get()->keyBy(fn (Marksheet $m) => (string) $m->student_master_pk);

        $toSign = 0;
        $waiting = 0;
        foreach ($codes as $code) {
            if ($rows[$code]['published'] || ! isset($records[$code]) || isset($records[$code]->signed[$as])) {
                continue;
            }
            if ($before !== null && ! isset($records[$code]->signed[$before])) {
                $waiting++;
            } else {
                $toSign++;
            }
        }
        if ($waiting) {
            return $fail(($waiting === 1 ? '1 marksheet is' : "{$waiting} marksheets are")." not verified by the {$before} yet. The {$before} verifies first, then the {$as}.", $as);
        }
        if ($toSign && ($problem = $this->signatureProblem($signature))) {
            return $fail($problem, $as);
        }
        $signaturePk = (int) $signature->pk;
        $now = now();

        [$signed, $published, $signedCodes] = DB::transaction(function () use ($rows, $codes, $driveId, $before, $as, $signaturePk, $user, $now) {
            $signed = 0;
            $published = 0;
            $signedCodes = [];
            foreach ($codes as $code) {
                $record = Marksheet::where('examination_drive_id', $driveId)->where('student_master_pk', (int) $code)
                    ->lockForUpdate()->first();
                if (! $record || $record->isPublished()) {
                    continue;
                }

                $put = $record->signed ?? [];
                if (isset($put[$as]) || ($before !== null && ! isset($put[$before]))) {
                    continue;
                }
                $put[$as] = ['signature' => $signaturePk, 'by' => $user->user_id, 'at' => $now->format('Y-m-d H:i:s')];

                $record->signed = $put;
                $record->modified_by = $user->user_id;
                $record->modified_date = $now;
                if ($as === 'COE') {
                    $signatures = array_map(fn ($s) => (int) $s['signature'], $put);
                    $snapshot = array_replace(array_diff_key($rows[$code], array_flip(['number', 'generated_on', 'published', 'status', 'state'])), ['signatures' => $signatures]);
                    $record->status = Marksheet::STATUS_PUBLISHED;
                    $record->published_by = $user->user_id;
                    $record->published_at = $now;
                    $record->snapshot = $snapshot;
                    $published++;
                }
                $record->save();
                $signed++;
                $signedCodes[] = $code;
            }

            return [$signed, $published, $signedCodes];
        });
        $this->rowCache = [];
        // UDC signed → the AAO is told; AAO signed → the COE (the COE's signature publishes: no bell).
        $this->notifyNextSigner($user, $as, array_map(fn ($c) => $rows[$c], $signedCodes), $driveId);

        return ['as' => $as, 'signed' => $signed, 'published' => $published, 'error' => null];
    }
}
