<?php

namespace App\Services\FC;

use App\DataTables\FC\FcFormOverviewDataTable;
use App\Models\FC\FcForm;
use Illuminate\Http\Request;

/**
 * "Registration: Complete / Incomplete" filter for the FC reports that are not the form
 * report itself (Descriptive Data, Special Assistant, Vision Statement, Pre-Medical History,
 * Bank report).
 *
 * The answer is taken FROM the form report, not re-derived: the form report's own query
 * (FcFormOverviewDataTable) with its own whereComplete()/whereIncomplete() rule, reduced to
 * the s1 key it resolves each tracker row to. So "Complete" here is exactly the trainees the
 * form report lists as Complete — same count, same people — including its handling of steps
 * that do not apply to a trainee and of tracker ids that are a roster pk.
 *
 * Read-only. Applied as `s1.<key> IN (...)`; every report this serves already joins
 * student_master_firsts as `s1`.
 */
class FcRegistrationCompletionFilter
{
    public const PARAM = 'f_completion';

    public const COMPLETE = 'complete';

    public const INCOMPLETE = 'incomplete';

    public function __construct(private FcStepApplicabilityService $applicability) {}

    /** The requested status, or null when the filter is not in use. */
    public function requested(Request $request): ?string
    {
        $value = strtolower(trim((string) $request->input(self::PARAM, '')));

        return in_array($value, [self::COMPLETE, self::INCOMPLETE], true) ? $value : null;
    }

    /**
     * Narrow $query (which joins student_master_firsts as `s1`) to the trainees of the
     * request's course whose registration has the requested status. No-op when the filter is
     * unused or no course is selected.
     *
     * @param  \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder  $query
     */
    public function apply($query, Request $request): void
    {
        $status = $this->requested($request);
        $formId = (int) $request->input('form_id', 0);
        if ($status === null || $formId <= 0) {
            return;
        }

        // Memoised on the request: a DataTables draw filters more than once (rows + count).
        $memoKey = 'fc_completion_keys:'.$formId.':'.$status;
        if (! $request->attributes->has($memoKey)) {
            $request->attributes->set($memoKey, $this->keys($formId, $status));
        }
        $keys = $request->attributes->get($memoKey);
        if ($keys === null) {
            return;   // course not found: leave the report as it was
        }

        $col = fc_user_col('student_master_firsts');
        if ($keys === []) {
            $query->whereRaw('1 = 0');
        } else {
            $query->whereIn("s1.{$col}", $keys);
        }
    }

    /** @return list<int|string>|null */
    private function keys(int $formId, string $status): ?array
    {
        $form = FcForm::find($formId);
        if (! $form) {
            return null;
        }

        $overview = new FcFormOverviewDataTable($form);
        $query = $overview->query();
        $tracker = $form->trackerStorageTable();

        if ($status === self::COMPLETE) {
            $this->applicability->whereComplete($query, $overview->steps, $tracker);
        } else {
            $this->applicability->whereIncomplete($query, $overview->steps, $tracker);
        }

        $col = fc_user_col('student_master_firsts');

        return $query
            ->select("s1.{$col}")
            ->whereNotNull("s1.{$col}")
            ->distinct()
            ->pluck($col)
            ->all();
    }
}
