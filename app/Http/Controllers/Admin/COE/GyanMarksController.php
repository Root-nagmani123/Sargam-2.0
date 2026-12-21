<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Controller;
use App\Models\COE\GyanSyncRun;
use App\Services\COE\Gyan\GyanException;
use App\Services\COE\Gyan\GyanMarksService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Gyan (Moodle) marks for a COE drive component (Evaluation Through = Gyan), used
 * by the Gyan panel of the faculty setup page. JSON only. Every action resolves the
 * component through GyanMarksService::context(), which checks the user against the
 * drive's subject mapping; nothing here talks to Gyan directly.
 */
class GyanMarksController extends Controller
{
    public function __construct(private GyanMarksService $gyan)
    {
    }

    /** Saved configuration + whether the user may change it. */
    public function config(Request $request, int $drive, int $subject, int $component): JsonResponse
    {
        return $this->guard($request, $drive, $subject, $component, false, function (array $ctx) {
            $link = $ctx['link'];

            return [
                'canEdit' => $ctx['canEdit'],
                'course' => $link ? ['id' => $link->moodle_course_id, 'name' => $link->moodle_course_name] : null,
                'selected' => $link ? $link->activities->map(fn ($a) => ['type' => $a->activity_type, 'id' => $a->moodle_instance_id])->values() : [],
            ];
        });
    }

    /** Gyan courses of the subject's faculty, for the course dropdown. */
    public function courses(Request $request, int $drive, int $subject, int $component): JsonResponse
    {
        return $this->guard($request, $drive, $subject, $component, false, fn (array $ctx) => ['courses' => $this->gyan->courses($ctx)]);
    }

    /** Assignments and quizzes of one of those courses. */
    public function activities(Request $request, int $drive, int $subject, int $component): JsonResponse
    {
        $data = $request->validate(['course' => ['required', 'integer', 'min:1']]);

        return $this->guard($request, $drive, $subject, $component, false, fn (array $ctx) => $this->gyan->activities($ctx, (int) $data['course']));
    }

    public function saveConfig(Request $request, int $drive, int $subject, int $component): JsonResponse
    {
        $data = $request->validate([
            'course' => ['required', 'integer', 'min:1'],
            'assign' => ['array', 'max:50'],
            'assign.*' => ['integer', 'min:1'],
            'quiz' => ['array', 'max:50'],
            'quiz.*' => ['integer', 'min:1'],
        ]);

        return $this->guard($request, $drive, $subject, $component, false, function (array $ctx) use ($request, $data) {
            $link = $this->gyan->saveConfig($ctx, $request->user(), (int) $data['course'], $data['assign'] ?? [], $data['quiz'] ?? []);

            return ['message' => 'Gyan setup saved: '.$link->activities->count().' activit'.($link->activities->count() === 1 ? 'y' : 'ies').' from '.$link->moodle_course_name.'.'];
        });
    }

    /** Fetched marks, computed component marks and the last fetch. */
    public function marks(Request $request, int $drive, int $subject, int $component): JsonResponse
    {
        return $this->guard($request, $drive, $subject, $component, true, fn (array $ctx) => $this->gyan->preview($ctx));
    }

    public function fetch(Request $request, int $drive, int $subject, int $component): JsonResponse
    {
        return $this->guard($request, $drive, $subject, $component, true, function (array $ctx) use ($request) {
            $run = $this->gyan->startFetch($ctx, $request->user())->fresh();

            return [
                'status' => $run->status,
                'message' => match ($run->status) {
                    GyanSyncRun::COMPLETED => "Marks fetched: {$run->graded} graded, {$run->not_graded} not graded, {$run->unmapped} OT(s) with no Gyan account.",
                    GyanSyncRun::FAILED => $run->error ?: 'Fetch failed.',
                    default => 'Fetching marks from Gyan…',
                },
            ];
        });
    }

    /** Use the complete component marks as draft marks in Sargam. */
    public function apply(Request $request, int $drive, int $subject, int $component): JsonResponse
    {
        return $this->guard($request, $drive, $subject, $component, true, function (array $ctx) use ($request) {
            $r = $this->gyan->apply($ctx, $request->user());

            return ['message' => "{$r['saved']} mark(s) saved as draft in Sargam"
                .($r['skipped'] ? "; {$r['skipped']} skipped (incomplete, approved or not yours)." : '.')
                .($r['no_attendance'] ? ' '.count($r['no_attendance']).' not used yet: attendance not marked on Attendance Records ('
                    .implode(', ', array_slice($r['no_attendance'], 0, 10)).(count($r['no_attendance']) > 10 ? ' …' : '').').' : '')
                .' Review and approve them in Result Entry.'];
        });
    }

    /** $requireGyan = false: Gyan Setup, which may open before the row is saved as Gyan. */
    private function guard(Request $request, int $drive, int $subject, int $component, bool $requireGyan, Closure $action): JsonResponse
    {
        try {
            $ctx = $this->gyan->context($request->user(), $drive, $subject, $component, $requireGyan);

            return response()->json($action($ctx));
        } catch (GyanException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status());
        }
    }
}
