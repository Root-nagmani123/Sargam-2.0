<?php

namespace App\Services\Knowledge;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Which notices ज्ञानकोश may pull from Sargam, and how each one is described.
 *
 * A notice is "published" while it is active, its display date has come, it
 * has not expired, it carries a document file, and it is not held back by
 * config/knowledge.php (personal or course-scoped notices). The same rule
 * decides the dashboard feed (notice_feed_base_query()), so the knowledge base
 * never quotes a notice the portal itself no longer shows.
 *
 * external_version is a hash of exactly what is served (metadata + file), so it
 * changes when the notice is edited or its file replaced, and only then.
 */
class NoticeKnowledgeFeed
{
    public const TABLE = 'notices_notification';

    public function externalId(int $noticePk): string
    {
        return config('knowledge.notice_id_prefix', 'SARGAM-NOTICE-') . $noticePk;
    }

    /**
     * Every notice currently published.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function publishedNotices()
    {
        $today = Carbon::today()->toDateString();

        // Coarse SQL pre-filter; holdBackReason() is the authority.
        return $this->noticeQuery()
            ->where('n.active_inactive', 1)
            ->where('n.display_date', '<=', $today)
            ->where('n.expiry_date', '>=', $today)
            ->whereNotNull('n.document')
            ->where('n.document', '<>', '')
            ->orderBy('n.pk')
            ->get()
            ->filter(fn ($notice) => $this->holdBackReason($notice) === null)
            ->values();
    }

    /**
     * Notices created on $date (created_at) that carry a file and may be shared.
     *
     * The display date is deliberately not checked, so a past date still returns
     * what was added that day. Notices that have expired (expiry_date before
     * today) are left out, as are deactivated, personal and course-scoped ones;
     * expiredBetween() lists the expired ones so ज्ञानकोश can withdraw them.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function createdOn(string $date)
    {
        $day = Carbon::parse($date)->startOfDay();

        // A range rather than DATE(created_at), so an index on created_at can be used.
        return $this->noticeQuery()
            ->where('n.created_at', '>=', $day)
            ->where('n.created_at', '<', $day->copy()->addDay())
            ->where('n.active_inactive', 1)
            ->where(fn ($q) => $q->whereNull('n.expiry_date')->orWhere('n.expiry_date', '>=', Carbon::today()->toDateString()))
            ->whereNotNull('n.document')
            ->where('n.document', '<>', '')
            ->orderBy('n.pk')
            ->get()
            ->filter(fn ($notice) => $this->holdBackReason($notice, false) === null)
            ->values();
    }

    /**
     * Notices whose expiry_date (last day shown on Sargam) falls between $from
     * and $to inclusive; $from null means no lower bound. The caller keeps $to
     * before today, so every row returned has really expired.
     *
     * Active state and the file are not checked: a notice that expired and was
     * later deactivated, or whose file was removed, must still be withdrawn.
     * Personal and course-scoped notices were never served, so they stay out.
     *
     * @return \Illuminate\Support\Collection<int, array{external_id: string, title: string, expired_on: string}>
     */
    public function expiredBetween(?string $from, string $to)
    {
        $query = $this->noticeQuery()
            ->whereNotNull('n.expiry_date')
            ->where('n.expiry_date', '<=', $to)
            ->whereNotNull('n.document')
            ->where('n.document', '<>', '');
        if ($from !== null) {
            $query->where('n.expiry_date', '>=', $from);
        }

        $excludeTypes = config('knowledge.notices.exclude_types', []);
        $includeCourse = (bool) config('knowledge.notices.include_course_notices');

        return $query->orderBy('n.expiry_date')->orderBy('n.pk')->get()
            ->reject(fn ($n) => in_array((string) $n->notice_type, $excludeTypes, true)
                || (! empty($n->course_master_pk) && ! $includeCourse))
            ->map(fn ($n) => [
                'external_id' => $this->externalId((int) $n->pk),
                'title' => trim((string) $n->notice_title),
                'expired_on' => Carbon::parse($n->expiry_date)->toDateString(),
            ])
            ->values();
    }

    /**
     * Null when the notice belongs in ज्ञानकोश, else why it does not.
     * $checkDates = false skips the display/expiry window (see createdOn()).
     */
    public function holdBackReason(object $notice, bool $checkDates = true): ?string
    {
        $today = Carbon::today()->toDateString();

        if ((int) $notice->active_inactive !== 1) {
            return 'deactivated on Sargam';
        }
        if ($checkDates && $notice->display_date !== null && Carbon::parse($notice->display_date)->toDateString() > $today) {
            return 'not yet displayed on Sargam';
        }
        if ($checkDates && $notice->expiry_date !== null && Carbon::parse($notice->expiry_date)->toDateString() < $today) {
            return 'expired on Sargam';
        }
        if (in_array((string) $notice->notice_type, config('knowledge.notices.exclude_types', []), true)) {
            return 'notice type "' . $notice->notice_type . '" is not shared Academy-wide';
        }
        if (! empty($notice->course_master_pk) && ! config('knowledge.notices.include_course_notices')) {
            return 'course-specific notice is not shared Academy-wide';
        }
        if ($this->documentPath($notice) === null) {
            return 'no document file';
        }

        return null;
    }

    /**
     * The edition of a published notice: its metadata (external_version
     * included), the absolute file path and the file name to serve it under.
     * Call only when holdBackReason() is null.
     *
     * @return array{fields: array<string, string>, path: string, filename: string}
     */
    public function describe(object $notice): array
    {
        $path = $this->documentPath($notice);
        $fields = $this->fields($notice);
        $fields['external_version'] = $this->version($fields, $path);

        return [
            'fields' => $fields,
            'path' => $path,
            'filename' => $this->filename($notice, $path),
        ];
    }

    /** @return array<string, string> */
    private function fields(object $notice): array
    {
        $department = trim((string) $notice->author_department);

        $fields = [
            'external_id' => $this->externalId((int) $notice->pk),
            'title' => trim((string) $notice->notice_title),
            'kind' => config('knowledge.notices.kind_map.' . $notice->notice_type)
                ?? config('knowledge.notices.default_kind', 'other'),
            'issued_on' => $notice->display_date ? Carbon::parse($notice->display_date)->toDateString() : null,
            'issued_by' => $department,
            'section' => $department,
        ];

        return array_filter($fields, fn ($v) => $v !== null && $v !== '');
    }

    private function version(array $fields, string $path): string
    {
        ksort($fields);

        return substr(hash('sha256', json_encode($fields, JSON_UNESCAPED_UNICODE) . '|' . hash_file('sha256', $path)), 0, 16);
    }

    private function documentPath(object $notice): ?string
    {
        $document = trim((string) ($notice->document ?? ''));
        if ($document === '') {
            return null;
        }

        // Older rows may carry the "public/" prefix of the store('public/...') form.
        $relative = preg_replace('#^/?(storage/|public/)#', '', $document);
        $disk = Storage::disk('public');

        return $disk->exists($relative) ? $disk->path($relative) : null;
    }

    private function filename(object $notice, string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'pdf';
        $slug = Str::limit(Str::slug((string) $notice->notice_title), 80, '') ?: 'notice';

        return $slug . '-' . $notice->pk . '.' . $extension;
    }

    private function noticeQuery()
    {
        return DB::table(self::TABLE . ' as n')
            ->leftJoin('user_credentials as notice_author', 'notice_author.pk', '=', 'n.created_by')
            ->leftJoin('employee_master as notice_author_emp', 'notice_author_emp.pk', '=', 'notice_author.user_id')
            ->leftJoin('department_master as notice_author_dept', 'notice_author_dept.pk', '=', 'notice_author_emp.department_master_pk')
            ->select(
                'n.pk', 'n.notice_title', 'n.notice_type', 'n.document', 'n.display_date', 'n.expiry_date',
                'n.course_master_pk', 'n.active_inactive',
                'notice_author_dept.department_name as author_department'
            );
    }
}
