<?php

namespace App\Services\COE;

use App\Models\QuestionPaper;
use App\Models\QuestionPaperLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * COE › Question Paper Management Logs: every look at and change to a question
 * paper, by whom (and on which screen), when and from which IP address.
 *
 * The controllers record after the action succeeds. A log that cannot be
 * written never undoes or blocks the action - it is reported to the app log.
 */
class QuestionPaperLogger
{
    /** The screen the action was taken on. */
    public const ROLE_FACULTY = 'Faculty';

    public const ROLE_RAJBHASHA = 'Rajbhasha';

    public const ROLE_COE = 'COE';

    /** Question Paper Approval (CC), 2026-12-21: the course's Course Coordinator. */
    public const ROLE_CC = 'Course Coordinator';

    /** What was acted on: the faculty's paper, or Rajbhasha's translation of it. */
    public const MODULE_PAPER = 'Exam Paper';

    public const MODULE_TRANSLATION = 'Translation';

    public const VIEWED = 'Viewed';

    public const OPENED = 'Opened in Editor';

    public const CREATED = 'Created';

    public const UPDATED = 'Updated';

    /** Save as Draft on the faculty's editor: kept for them, not a version (QuestionPaperDrafts). */
    public const DRAFT_SAVED = 'Draft Saved';

    public const DELETED = 'Deleted';

    public const SENT = 'Sent for Approval';

    /** The faculty sent a paper Pending Verification back to Rajbhasha to translate again. */
    public const SENT_BACK = 'Sent back to Rajbhasha';

    public const FROZEN = 'Frozen';

    public const UNFROZEN = 'Unfrozen';

    public const PRINTED = 'Printed';

    /** The Course Coordinator approved / rejected a frozen paper and its key for the ticked users. */
    public const CC_APPROVED = 'Approved by CC';

    public const CC_REJECTED = 'Rejected by CC';

    /** The faculty changed who may see a published paper and its key (Update Access); it goes to the CC again. */
    public const ACCESS_UPDATED = 'Access Updated';

    /** The editor covered the paper: the window was left or PrintScreen pressed - a possible screen capture. */
    public const HIDDEN = 'Paper Hidden';

    /** Why the editor covered the paper (its report) → the log's detail. */
    public const HIDDEN_REASONS = [
        'left' => 'Window left',
        'printscreen' => 'PrintScreen key',
    ];

    /** Action → badge colour key (coe-log-badge--*), in the Status filter's order. */
    public const ACTIONS = [
        self::VIEWED => 'blue',
        self::OPENED => 'blue',
        self::CREATED => 'green',
        self::UPDATED => 'amber',
        self::DRAFT_SAVED => 'amber',
        self::SENT => 'green',
        self::SENT_BACK => 'amber',
        self::FROZEN => 'teal',
        self::UNFROZEN => 'red',
        self::PRINTED => 'amber',
        self::CC_APPROVED => 'green',
        self::CC_REJECTED => 'red',
        self::ACCESS_UPDATED => 'amber',
        self::HIDDEN => 'red',
        self::DELETED => 'red',
    ];

    public const ROLES = [
        self::ROLE_FACULTY => 'blue',
        self::ROLE_RAJBHASHA => 'purple',
        self::ROLE_COE => 'red',
        self::ROLE_CC => 'teal',
    ];

    public function record(string $role, string $module, string $action, QuestionPaper|int|null $paper, ?string $detail = null): void
    {
        try {
            $user = auth()->user();
            $request = request();

            QuestionPaperLog::create([
                'question_paper_id' => $paper instanceof QuestionPaper ? $paper->id : $paper,
                'user_id' => $user?->getAuthIdentifier(),
                'user_name' => $user
                    ? (trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: ($user->name ?? 'User'))
                    : 'System',
                'role' => $role,
                'module' => $module,
                'action' => $action,
                'detail' => $detail,
                'ip_address' => $request?->ip(),
                'user_agent' => mb_substr((string) $request?->userAgent(), 0, 255) ?: null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('COE question paper log not written', [
                'action' => $action,
                'paper' => $paper instanceof QuestionPaper ? $paper->id : $paper,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * The Logs screen's rows as one SQL query, so the screen asks for a page (or an
     * export) and never loads the whole log, which only grows. $module narrows it
     * (the Translated tab).
     *
     * $filters: the screen's filters, each an exact match as on the old client grid:
     * drive (drive name), batch (academic session), faculty (trimmed full name),
     * action (Status). $search: every word must appear in one of the columns shown
     * (date as shown, user, role, module, paper code, detail, action, IP); the
     * Location column is worked out from the IP, so it is not searched.
     * $sort: a key of SORTS, newest first when none (ties newest first too).
     */
    public function query(?string $module, array $filters = [], ?string $search = null, ?string $sort = null, string $dir = 'desc'): Builder
    {
        $q = QuestionPaperLog::query()
            ->from('question_paper_logs as l')
            ->leftJoin('question_papers as qp', 'qp.id', '=', 'l.question_paper_id')   // deleted papers too, as paper()
            ->leftJoin('examination_drives as d', 'd.id', '=', 'qp.examination_drive_id')
            ->leftJoin('faculty_master as f', 'f.pk', '=', 'qp.faculty_master_pk')
            ->select('l.*')
            ->when($module, fn ($q) => $q->where('l.module', $module));

        foreach (self::FILTERS as $key => $column) {
            $value = trim((string) ($filters[$key] ?? ''));
            if ($value !== '') {
                $q->where(DB::raw($column), $value);
            }
        }

        foreach (preg_split('/\s+/u', trim((string) $search), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%'.addcslashes($word, '\\%_').'%';
            $q->where(function ($w) use ($like) {
                foreach (self::SEARCHED as $column) {
                    $w->orWhere(DB::raw($column), 'like', $like);
                }
            });
        }

        $dir = $dir === 'asc' ? 'asc' : 'desc';
        if ($sort !== null && isset(self::SORTS[$sort])) {
            $q->orderBy(DB::raw(self::SORTS[$sort]), $dir);
        }
        $newest = $sort === 'at' ? $dir : 'desc';

        return $q->orderBy('l.created_at', $newest)->orderBy('l.id', $newest);
    }

    /** Screen filter → the SQL it matches exactly (the old grid matched the row's text). */
    public const FILTERS = [
        'drive' => 'd.drive_name',
        'batch' => 'd.academic_session',
        'faculty' => 'TRIM(f.full_name)',
        'action' => 'l.action',
    ];

    /** The columns a search word may match: the cells' text (Date & Time as shown). */
    private const SEARCHED = [
        "DATE_FORMAT(l.created_at, '%d/%m/%Y, %h:%i %p')",
        'l.user_name', 'l.role', 'l.module', 'qp.paper_code', 'l.detail', 'l.action', 'l.ip_address',
    ];

    /** Column key → what it sorts on (Location: by IP). */
    public const SORTS = [
        'at' => 'l.created_at',
        'user' => 'l.user_name',
        'role' => 'l.role',
        'module' => 'l.module',
        'code' => 'qp.paper_code',
        'action' => 'l.action',
        'ip' => 'l.ip_address',
        'location' => 'l.ip_address',
    ];

    /**
     * The Drive Name / Batch / Faculty filters' options: the values the logged
     * papers have (of $module), sorted, without blanks. Read from the papers that
     * have a log entry (the log's question_paper_id index), not from the log itself.
     *
     * @return array{drives: Collection<int, string>, batches: Collection<int, string>, faculties: Collection<int, string>}
     */
    public function filterOptions(?string $module): array
    {
        $logged = fn () => DB::table('question_papers as qp')->whereExists(fn ($e) => $e
            ->select(DB::raw(1))->from('question_paper_logs as l')
            ->whereColumn('l.question_paper_id', 'qp.id')
            ->when($module, fn ($e) => $e->where('l.module', $module)));
        $tidy = fn (Collection $values) => $values->reject(fn ($v) => $v === null)
            ->map(fn ($v) => (string) $v)->unique()->sort()->values();

        return [
            'drives' => $tidy($logged()->join('examination_drives as d', 'd.id', '=', 'qp.examination_drive_id')
                ->distinct()->pluck('d.drive_name')),
            'batches' => $tidy($logged()->join('examination_drives as d', 'd.id', '=', 'qp.examination_drive_id')
                ->distinct()->pluck('d.academic_session')),
            'faculties' => $tidy($logged()->join('faculty_master as f', 'f.pk', '=', 'qp.faculty_master_pk')
                ->distinct()->pluck('f.full_name')->map(fn ($v) => $v === null ? null : trim($v))),
        ];
    }

    /**
     * Logs (one page, or an export) shaped for the Logs screen.
     *
     * @return Collection<int, array{at:Carbon, user_name:string, role:string, module:string, action:string,
     *     detail:?string, paper_code:string, paper_name:string, drive:string, batch:string, faculty:string,
     *     ip_address:string, location:string}>
     */
    public function shape(EloquentCollection $logs): Collection
    {
        // Only the rows asked for (one page, or one export) load their papers.
        return $logs->load(['paper.drive', 'paper.faculty', 'paper.component.component'])
            ->toBase()
            ->map(fn (QuestionPaperLog $log) => [
                'at' => $log->created_at,
                'user_name' => $log->user_name,
                'role' => $log->role,
                'module' => $log->module,
                'action' => $log->action,
                'detail' => $log->detail,
                'paper_code' => $log->paper->paper_code ?? '-',
                // "Subject — Component" (one paper per component since 2026-12-07).
                'paper_name' => $log->paper ? $log->paper->displayName() : '-',
                'drive' => $log->paper->drive->drive_name ?? '-',
                'batch' => (string) ($log->paper->drive->academic_session ?? '-'),
                'faculty' => trim($log->paper->faculty->full_name ?? '-'),
                'ip_address' => $log->ip_address ?? '-',
                'location' => self::location($log->ip_address),
            ]);
    }

    /**
     * Where the request came from, as far as the IP alone tells: the
     * institute's own network (a private / local address) or outside it. A
     * city needs a geo-IP lookup, which would send the address to a third party.
     */
    public static function location(?string $ip): string
    {
        if (! $ip || ! filter_var($ip, FILTER_VALIDATE_IP)) {
            return '-';
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
            ? 'Outside Network'
            : 'Internal Network';
    }
}
