<?php

namespace App\Services;

use App\Support\DeviceSessionGuard;
use App\Support\SargamApp;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Push notifications to the Android app through Firebase Cloud Messaging (HTTP v1).
 *
 * Every bell notification (NotificationService) is also pushed to the receiver's
 * signed-in phones. A phone's FCM token sits on its remembered sign-in in
 * remember_tokens (MobileAppController::pushToken), so signing out, or a password
 * change that ends that sign-in, stops its pushes too.
 *
 * Off until config('services.fcm.credentials') names the Firebase service-account JSON.
 */
class PushService
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /**
     * Where a tapped push opens (public/js/app-native.js): the notification's own page, which
     * the app asks the bell's mark-read-redirect for with data.notification_id; this route,
     * the app's Alerts tab, when there is no id or no page.
     */
    public const ROUTE = '/app#alerts';

    public function enabled(): bool
    {
        return $this->credentials() !== null;
    }

    /**
     * Pushes after the response is sent, so the page that created the notification does
     * not wait for FCM, and only once the notification's transaction (if any) commits.
     */
    public function notifyAfterResponse(array $userIds, string $title, string $message, array $notificationPks = []): void
    {
        if ($userIds === [] || ! $this->enabled()) {
            return;
        }

        DB::afterCommit(fn () => app()->terminating(fn () => $this->send($userIds, $title, $message, $notificationPks)));
    }

    /**
     * @param  array<int>  $userIds  user_credentials.user_id, as notifications.receiver_user_id
     * @param  array<int, int>  $notificationPks  each receiver's notifications.pk, by user_id: a tap opens it
     */
    public function send(array $userIds, string $title, string $message, array $notificationPks = []): void
    {
        $credentials = $this->credentials();
        if ($credentials === null) {
            return;
        }

        try {
            $tokens = DB::table(DeviceSessionGuard::TABLE.' as rt')
                ->join('user_credentials as uc', 'uc.pk', '=', 'rt.user_id')
                ->whereIn('uc.user_id', $userIds)
                ->whereNotNull('rt.push_token')
                ->where('rt.last_used_at', '>=', now()->subMinutes(SargamApp::REMEMBER_MINUTES))
                ->pluck('uc.user_id', 'rt.push_token')   // token => receiver
                ->all();
            if ($tokens === []) {
                return;
            }

            $url = "https://fcm.googleapis.com/v1/projects/{$credentials['project_id']}/messages:send";
            $accessToken = $this->accessToken($credentials);
            $notification = [
                'title' => Str::limit(trim(strip_tags($title)), 100),
                // NotificationService may append an invisible marker and payload after U+2060.
                'body' => Str::limit(trim(strip_tags(Str::before($message, "\u{2060}"))), 200),
            ];

            foreach (array_chunk($tokens, 50, true) as $chunk) {
                $responses = Http::pool(fn (Pool $pool) => array_map(
                    fn ($token, $userId) => $pool->as($token)->withToken($accessToken)->timeout(10)->post($url, ['message' => [
                        'token' => $token,
                        'notification' => $notification,
                        // FCM data values must be strings.
                        'data' => ['route' => self::ROUTE] + (isset($notificationPks[$userId]) ? ['notification_id' => (string) $notificationPks[$userId]] : []),
                        // PRIVATE: a locked phone shows that a notification came, not what it says.
                        'android' => ['priority' => 'high', 'notification' => ['visibility' => 'PRIVATE']],
                    ]]),
                    array_keys($chunk),
                    $chunk
                ));

                // 404 UNREGISTERED: the app was uninstalled or its token replaced.
                $gone = array_keys(array_filter($responses, fn ($r) => $r instanceof Response && $r->status() === 404));
                if ($gone !== []) {
                    DB::table(DeviceSessionGuard::TABLE)->whereIn('push_token', $gone)->update(['push_token' => null]);
                }
                // Anything else FCM refused (bad key, API disabled, quota) would otherwise fail silently.
                foreach ($responses as $response) {
                    if (! ($response instanceof Response)) {
                        Log::warning('Push notification not sent: '.$response->getMessage());
                    } elseif ($response->failed() && $response->status() !== 404) {
                        Log::warning('Push notification not sent: FCM answered '.$response->status().' '.Str::limit($response->body(), 300));
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Push notification not sent: '.$e->getMessage());
        }
    }

    /** An OAuth access token for FCM, from a JWT signed with the service account's key. */
    private function accessToken(array $credentials): string
    {
        return Cache::remember('fcm_access_token:'.md5($credentials['client_email']), now()->addMinutes(50), function () use ($credentials) {
            $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $now = time();
            $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode([
                'iss' => $credentials['client_email'],
                'scope' => self::SCOPE,
                'aud' => $credentials['token_uri'],
                'iat' => $now,
                'exp' => $now + 3600,
            ]));
            if (! openssl_sign($unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new \RuntimeException('the FCM service-account key cannot sign');
            }

            return (string) Http::asForm()->timeout(10)->post($credentials['token_uri'], [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.$b64($signature),
            ])->throw()->json('access_token');
        });
    }

    /** @return array{project_id: string, client_email: string, private_key: string, token_uri: string}|null */
    private function credentials(): ?array
    {
        $path = config('services.fcm.credentials');
        if (! $path || ! is_readable($path)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($path), true);

        return is_array($json) && isset($json['project_id'], $json['client_email'], $json['private_key'])
            ? $json + ['token_uri' => 'https://oauth2.googleapis.com/token']
            : null;
    }
}
