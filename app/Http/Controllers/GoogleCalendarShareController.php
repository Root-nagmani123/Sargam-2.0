<?php

namespace App\Http\Controllers;

use App\Jobs\SyncTimetableEventJob;
use App\Models\GcalShareLog;
use App\Models\GcalShareTarget;
use App\Services\GoogleCalendar\FeedTokenService;
use App\Services\GoogleCalendar\RecipientAllowlist;
use App\Services\GoogleCalendar\SessionPayloadBuilder;
use App\Services\GoogleCalendar\TimetableSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * "Share to Google Calendar" on My Timetable.
 *
 * Only for the signed-in person's own timetable, never anyone else's:
 *   Faculty: their registered address already receives invitations; an
 *            address typed here is added as a further guest on their sessions.
 *   Officer Trainee: their own subscription link, an "Add to Google Calendar"
 *            button, and an address typed here is emailed its own link, which
 *            stops working when that share is removed.
 */
class GoogleCalendarShareController extends Controller
{
    /** Extra addresses one person may share with at a time. */
    private const MAX_SHARES = 5;

    /** Days ahead synced at once when a faculty share changes; later weeks follow the weekly run. */
    private const FACULTY_RESYNC_DAYS = 14;

    public function status(FeedTokenService $tokens): JsonResponse
    {
        $viewer = $this->viewer();
        if (! $viewer) {
            return response()->json(['available' => false, 'message' => 'Google Calendar sharing is for Officer Trainees and faculty.'], 403);
        }

        $shares = $this->shares($viewer)->map(fn (GcalShareTarget $t) => [
            'id' => $t->id,
            'email' => $t->email,
            'since' => optional($t->created_at)->toDateString(),
        ])->values();

        $payload = [
            'available' => $this->available($viewer),
            'type' => $viewer['type'],
            'own_email' => $viewer['email'],
            'shares' => $shares,
            'max_shares' => self::MAX_SHARES,
        ];

        if ($viewer['type'] === GcalShareTarget::PERSON_STUDENT && $payload['available']) {
            $payload += $this->links($tokens->tokenFor($viewer['type'], $viewer['pk'], auth()->id()));
        }

        if ($viewer['type'] === GcalShareTarget::PERSON_FACULTY) {
            $payload['recent'] = $this->recentForFaculty($viewer);
        }

        return response()->json($payload);
    }

    public function share(Request $request, FeedTokenService $tokens, SessionPayloadBuilder $builder): JsonResponse
    {
        $viewer = $this->viewer();
        if (! $viewer) {
            abort(403);
        }
        if (! $this->available($viewer)) {
            return response()->json(['message' => 'Google Calendar sharing is not switched on yet.'], 409);
        }

        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:191']]);
        $email = strtolower(trim($data['email']));

        if ($viewer['email'] && $email === strtolower(trim($viewer['email']))) {
            return response()->json(['message' => $viewer['type'] === GcalShareTarget::PERSON_FACULTY
                ? 'Your registered address already receives your sessions.'
                : 'That is your registered address. Use "Add to Google Calendar" above instead.'], 422);
        }

        $existing = GcalShareTarget::firstOrNew([
            'person_type' => $viewer['type'],
            'person_pk' => $viewer['pk'],
            'email' => $email,
        ]);
        if ($existing->exists && $existing->active && $existing->source === GcalShareTarget::SOURCE_MANUAL) {
            return response()->json(['message' => 'Already shared with '.$email.'.'], 422);
        }
        if ($this->shares($viewer)->count() >= self::MAX_SHARES) {
            return response()->json(['message' => 'You can share with at most '.self::MAX_SHARES.' addresses. Remove one first.'], 422);
        }

        $existing->fill([
            'user_id' => auth()->id(),
            'source' => GcalShareTarget::SOURCE_MANUAL,
            'active' => true,
            'created_by' => auth()->id(),
            'revoked_at' => null,
            'revoked_by' => null,
        ])->save();

        if ($viewer['type'] === GcalShareTarget::PERSON_FACULTY) {
            $this->resyncFaculty($viewer, $builder);
            self::writeLog($existing, 'share', GcalShareLog::STATUS_SUCCESS, null);

            return response()->json([
                'message' => 'Added. Your sessions for the next two weeks will appear in that calendar shortly; later weeks follow automatically.',
            ]);
        }

        $this->emailLink($existing, $viewer, $tokens->tokenForShareTarget($existing, auth()->id()));

        return response()->json(['message' => 'A link to your timetable is on its way to '.$email.'.']);
    }

    public function unshare(int $target, FeedTokenService $tokens, SessionPayloadBuilder $builder): JsonResponse
    {
        $viewer = $this->viewer();
        if (! $viewer) {
            abort(403);
        }

        $share = GcalShareTarget::query()
            ->where('id', $target)
            ->where('person_type', $viewer['type'])
            ->where('person_pk', $viewer['pk'])
            ->where('source', GcalShareTarget::SOURCE_MANUAL)
            ->where('active', true)
            ->first();
        if (! $share) {
            abort(404);
        }

        $share->fill(['active' => false, 'revoked_at' => now(), 'revoked_by' => auth()->id()])->save();

        if ($viewer['type'] === GcalShareTarget::PERSON_FACULTY) {
            $this->resyncFaculty($viewer, $builder);
        } else {
            $tokens->revokeShareTarget($share);
        }
        self::writeLog($share, 'unshare', GcalShareLog::STATUS_SUCCESS, null);

        return response()->json(['message' => 'Stopped sharing with '.$share->email.'.']);
    }

    /** Officer Trainee: replace their own link (an old copy stops working). */
    public function resetLink(FeedTokenService $tokens): JsonResponse
    {
        $viewer = $this->viewer();
        if (! $viewer || $viewer['type'] !== GcalShareTarget::PERSON_STUDENT || ! $this->available($viewer)) {
            abort(403);
        }

        $links = $this->links($tokens->regenerate($viewer['type'], $viewer['pk'], auth()->id()));

        return response()->json($links + [
            'message' => 'New link made. The old one has stopped working; add the new one to Google Calendar again.',
        ]);
    }

    /**
     * The signed-in person, as the timetable knows them.
     *
     * @return array{type: string, pk: int, email: ?string, name: ?string}|null
     */
    private function viewer(): ?array
    {
        if (isTraineeLogin()) {
            $pk = (int) auth_student_master_pk();
            if ($pk <= 0) {
                return null;
            }
            $row = DB::table('student_master')->where('pk', $pk)->first(['email', 'display_name', 'first_name', 'last_name']);

            return [
                'type' => GcalShareTarget::PERSON_STUDENT,
                'pk' => $pk,
                'email' => $row->email ?? null,
                'name' => trim((string) ($row->display_name ?? '')) ?: trim(($row->first_name ?? '').' '.($row->last_name ?? '')) ?: null,
            ];
        }

        if (is_faculty_portal_user()) {
            $pk = (int) get_auth_faculty_master_pk();
            if ($pk <= 0) {
                return null;
            }
            $row = DB::table('faculty_master')->where('pk', $pk)->first(['email_id', 'alternate_email_id', 'full_name']);

            return [
                'type' => GcalShareTarget::PERSON_FACULTY,
                'pk' => $pk,
                'email' => trim((string) ($row->email_id ?? '')) ?: ($row->alternate_email_id ?? null),
                'name' => $row->full_name ?? null,
            ];
        }

        return null;
    }

    private function available(array $viewer): bool
    {
        return $viewer['type'] === GcalShareTarget::PERSON_STUDENT
            ? (bool) config('gcal.feed.enabled')
            : (bool) config('gcal.enabled');
    }

    private function shares(array $viewer)
    {
        return GcalShareTarget::query()
            ->where('person_type', $viewer['type'])
            ->where('person_pk', $viewer['pk'])
            ->where('source', GcalShareTarget::SOURCE_MANUAL)
            ->where('active', true)
            ->orderBy('id')
            ->get();
    }

    /** @return array{feed_url: string, google_url: string} */
    private function links(string $token): array
    {
        $url = route('gcal.feed', ['token' => $token]);

        return [
            'feed_url' => $url,
            // Opens Google Calendar's "Add calendar by URL" for the feed.
            'google_url' => 'https://calendar.google.com/calendar/render?cid='.rawurlencode(preg_replace('#^https?://#', 'webcal://', $url)),
        ];
    }

    private function resyncFaculty(array $viewer, SessionPayloadBuilder $builder): void
    {
        $today = CarbonImmutable::now((string) config('gcal.timezone'))->startOfDay();
        $pks = $builder->timetablePksForFaculty($viewer['pk'], $today, $today->addDays(self::FACULTY_RESYNC_DAYS));

        try {
            SyncTimetableEventJob::dispatchFor($pks, TimetableSyncService::TRIGGER_MANUAL, auth()->id());
        } catch (\Throwable $e) {
            // The nightly gcal:reconcile catches these sessions up.
            Log::warning('Google Calendar share: could not queue faculty '.$viewer['pk'].' sessions: '.$e->getMessage());
        }
    }

    /** The last few outcomes for this faculty member's addresses. */
    private function recentForFaculty(array $viewer): array
    {
        $emails = $this->shares($viewer)->pluck('email')->push(strtolower(trim((string) $viewer['email'])))->filter()->unique()->values()->all();
        if (! $emails) {
            return [];
        }

        return GcalShareLog::query()
            ->whereIn('email', $emails)
            ->orderByDesc('id')
            ->limit(5)
            ->get(['email', 'action', 'status', 'created_at'])
            ->map(fn ($l) => [
                'email' => $l->email,
                'action' => $l->action,
                'status' => $l->status,
                'at' => optional($l->created_at)->format('d M Y H:i'),
            ])
            ->all();
    }

    private function emailLink(GcalShareTarget $share, array $viewer, string $token): void
    {
        $links = $this->links($token);
        $name = $viewer['name'] ?: 'An Officer Trainee';
        $body = "{$name} has shared their Sargam timetable with you.\n\n"
            ."Add it to Google Calendar:\n{$links['google_url']}\n\n"
            ."Or add this address in any calendar app (\"subscribe by URL\"):\n{$links['feed_url']}\n\n"
            ."Google Calendar refreshes a subscribed calendar every few hours, so a change can take that long to appear.\n"
            .'The link shows the timetable only. It stops working if the sharing is withdrawn.';

        $shareId = (int) $share->id;
        $address = $share->email;
        $userId = auth()->id();

        if (! RecipientAllowlist::allows($address)) {
            self::writeLog($share, 'share', GcalShareLog::STATUS_SKIPPED, 'Test mode: not in GCAL_ONLY_EMAILS, so no email was sent.', $userId);

            return;
        }

        dispatch(static function () use ($address, $body, $shareId, $userId) {
            $share = GcalShareTarget::find($shareId);
            try {
                Mail::raw($body, fn ($mail) => $mail->to($address)->subject('Sargam: a timetable shared with you'));
                if ($share) {
                    self::writeLog($share, 'share', GcalShareLog::STATUS_SUCCESS, null, $userId);
                }
            } catch (\Throwable $e) {
                Log::error('Google Calendar share: link email failed.', ['share' => $shareId, 'error' => $e->getMessage()]);
                if ($share) {
                    self::writeLog($share, 'share', GcalShareLog::STATUS_FAILED, 'Email could not be sent: '.mb_substr($e->getMessage(), 0, 500), $userId);
                }
            }
        })->afterResponse();
    }

    private static function writeLog(GcalShareTarget $share, string $action, string $status, ?string $error, ?int $userId = null): void
    {
        GcalShareLog::create([
            'share_target_id' => $share->id,
            'email' => $share->email,
            'action' => $action,
            'status' => $status,
            'trigger' => TimetableSyncService::TRIGGER_MANUAL,
            'error_message' => $error,
            'created_by' => $userId ?? auth()->id(),
        ]);
    }
}
