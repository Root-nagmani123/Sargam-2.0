<?php

namespace App\Services\GoogleCalendar;

use App\Models\GcalFeedToken;
use App\Models\GcalShareTarget;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;

/**
 * Secret subscription links. Whoever holds a link can read that person's
 * timetable, nothing else.
 *
 * A person has their own link (share_target_id null), and one more link per
 * address they shared their timetable with, so stopping one share revokes only
 * the link that address received.
 *
 * The database holds an HMAC of the token (keyed with APP_KEY) for lookup, and
 * the token encrypted so My Timetable can show the same link again. Rotating
 * APP_KEY therefore invalidates every link; people subscribe again.
 */
class FeedTokenService
{
    public function __construct(
        private readonly StringEncrypter $encrypter,
        private readonly string $appKey,
    ) {
    }

    /** The person's own link token, made on first use. */
    public function tokenFor(string $personType, int $personPk, ?int $createdBy = null): string
    {
        return $this->current($personType, $personPk, null, $createdBy);
    }

    /** The link token sent to one shared address, made on first use. */
    public function tokenForShareTarget(GcalShareTarget $target, ?int $createdBy = null): string
    {
        return $this->current($target->person_type, (int) $target->person_pk, (int) $target->id, $createdBy);
    }

    /** Revoke the person's own link and make a new one. Shared links are untouched. */
    public function regenerate(string $personType, int $personPk, ?int $createdBy = null): string
    {
        $this->revoke($personType, $personPk);

        return $this->issue($personType, $personPk, null, $createdBy);
    }

    /** Revoke the person's own link. */
    public function revoke(string $personType, int $personPk): void
    {
        $this->live($personType, $personPk, null)->update(['revoked_at' => now()]);
    }

    public function revokeShareTarget(GcalShareTarget $target): void
    {
        $this->live($target->person_type, (int) $target->person_pk, (int) $target->id)->update(['revoked_at' => now()]);
    }

    /** The live token record for a link, or null. */
    public function resolve(string $token): ?GcalFeedToken
    {
        if (! preg_match('/^[a-f0-9]{40}$/', $token)) {
            return null;
        }

        return GcalFeedToken::query()
            ->where('token_hash', $this->hash($token))
            ->whereNull('revoked_at')
            ->first();
    }

    private function current(string $personType, int $personPk, ?int $shareTargetId, ?int $createdBy): string
    {
        $current = $this->live($personType, $personPk, $shareTargetId)->latest('id')->first();

        if ($current) {
            try {
                return $this->encrypter->decryptString($current->token_encrypted);
            } catch (DecryptException $e) {
                // APP_KEY changed: the stored link is dead anyway.
                $current->update(['revoked_at' => now()]);
            }
        }

        return $this->issue($personType, $personPk, $shareTargetId, $createdBy);
    }

    private function live(string $personType, int $personPk, ?int $shareTargetId)
    {
        $query = GcalFeedToken::query()
            ->where('person_type', $personType)
            ->where('person_pk', $personPk)
            ->whereNull('revoked_at');

        return $shareTargetId === null
            ? $query->whereNull('share_target_id')
            : $query->where('share_target_id', $shareTargetId);
    }

    private function issue(string $personType, int $personPk, ?int $shareTargetId, ?int $createdBy): string
    {
        $token = bin2hex(random_bytes(20));

        GcalFeedToken::create([
            'person_type' => $personType,
            'person_pk' => $personPk,
            'share_target_id' => $shareTargetId,
            'token_hash' => $this->hash($token),
            'token_encrypted' => $this->encrypter->encryptString($token),
            'created_by' => $createdBy,
        ]);

        return $token;
    }

    private function hash(string $token): string
    {
        return hash_hmac('sha256', $token, 'gcal-feed|'.$this->appKey);
    }
}
