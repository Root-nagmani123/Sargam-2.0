<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GcalShareTarget;
use App\Services\GoogleCalendar\FeedTokenService;
use App\Services\GoogleCalendar\IcsCalendarWriter;
use App\Services\GoogleCalendar\SessionPayloadBuilder;
use App\Services\GoogleCalendar\SessionPlan;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * An Officer Trainee's timetable as an iCalendar subscription feed.
 *
 * No login: Google Calendar's servers fetch it. The secret token in the URL is
 * the only credential, so every refusal looks the same (404), a token is
 * limited per minute, and an address guessing tokens is limited too.
 */
class CalendarFeedController extends Controller
{
    public function show(Request $request, string $token, FeedTokenService $tokens, SessionPayloadBuilder $builder, IcsCalendarWriter $writer): Response
    {
        if (! config('gcal.feed.enabled')) {
            abort(404);
        }

        $missKey = 'gcal-feed-miss:'.$request->ip();
        if (RateLimiter::tooManyAttempts($missKey, 30)) {
            return $this->tooMany($missKey);
        }

        $feed = $tokens->resolve($token);
        if (! $feed || $feed->person_type !== GcalShareTarget::PERSON_STUDENT) {
            RateLimiter::hit($missKey, 60);
            abort(404);
        }

        $hitKey = 'gcal-feed:'.$feed->id;
        if (RateLimiter::tooManyAttempts($hitKey, max(1, (int) config('gcal.feed.rate_limit', 20)))) {
            return $this->tooMany($hitKey);
        }
        RateLimiter::hit($hitKey, 60);

        $ics = Cache::remember(
            'gcal-feed-ics:'.$feed->id,
            now()->addMinutes(max(1, (int) config('gcal.feed.cache_minutes', 10))),
            fn () => $this->build($feed->person_pk, $builder, $writer)
        );

        if (! $feed->last_accessed_at || $feed->last_accessed_at->lt(now()->subHour())) {
            $feed->forceFill(['last_accessed_at' => now()])->save();
        }

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="timetable.ics"',
            'Cache-Control' => 'private, max-age=300',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function build(int $studentPk, SessionPayloadBuilder $builder, IcsCalendarWriter $writer): string
    {
        $tz = (string) config('gcal.timezone', 'Asia/Kolkata');
        $today = CarbonImmutable::now($tz)->startOfDay();
        $pks = $builder->timetablePksForStudent(
            $studentPk,
            $today->subDays(max(0, (int) config('gcal.feed.past_days', 14))),
            $today->addDays(max(1, (int) config('gcal.feed.future_days', 90)))
        );

        $events = [];
        foreach ($builder->plansFor($pks, false) as $plan) {
            if ($plan->action === SessionPlan::SYNC) {
                $events[] = $plan->payload;
            }
        }

        return $writer->render((string) config('gcal.feed.calendar_name'), $tz, $events);
    }

    private function tooMany(string $key): Response
    {
        return response('Too many requests', 429, ['Retry-After' => (string) RateLimiter::availableIn($key)]);
    }
}
