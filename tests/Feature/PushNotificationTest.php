<?php

namespace Tests\Feature;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\PushService;
use App\Support\DeviceSessionGuard;
use App\Support\SargamApp;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Android app push notifications (docs/mobile-app.md): the phone's token is kept on its
 * remembered sign-in, and every bell notification is pushed to the receiver's phones.
 */
class PushNotificationTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    private const APP_UA = 'Mozilla/5.0 (Linux; Android 14; Pixel 8 Build/AP2A; wv) AppleWebKit/537.36 Chrome/140.0 Mobile Safari/537.36 SargamApp';

    private const PHONE_TOKEN = 'fcmPhoneToken_abc:APA91b-0123456789';

    /** Two open student logins with distinct user_ids (the notifications' receiver key). */
    private function users(): array
    {
        $users = User::query()->where('user_category', 'S')->where('user_id', '>', 0)
            ->whereNotIn('pk', array_keys(AccountDeletionRequest::closedAccountPks()))
            ->orderBy('pk')->limit(50)->get()->unique('user_id')->take(2)->values();
        if ($users->count() < 2) {
            $this->markTestSkipped('needs two logins');
        }

        return $users->all();
    }

    /** [cookie value, hashed token] of a remembered app sign-in made $minutesAgo minutes ago. */
    private function phone(User $user, int $minutesAgo = 0, ?string $pushToken = null): array
    {
        $token = Str::random(60);
        DB::table(DeviceSessionGuard::TABLE)->insert([
            'token' => DeviceSessionGuard::hashToken($token),
            'user_id' => $user->pk,
            'created_at' => now()->subMinutes($minutesAgo),
            'last_used_at' => now()->subMinutes($minutesAgo),
            'push_token' => $pushToken,
        ]);

        return [$user->pk.'|'.$token.'|'.$user->getAuthPassword(), DeviceSessionGuard::hashToken($token)];
    }

    private function pushTokenOf(string $hashedToken): ?string
    {
        return DB::table(DeviceSessionGuard::TABLE)->where('token', $hashedToken)->value('push_token');
    }

    /** A service-account file with a fresh RSA key; returns the public key. */
    private function configureFcm(): string
    {
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        // Windows PHP builds (XAMPP) find no openssl.cnf unless told: only key generation needs it.
        $bundled = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (! getenv('OPENSSL_CONF') && is_file($bundled)) {
            $options['config'] = $bundled;
        }
        $key = openssl_pkey_new($options);
        if ($key === false) {
            $this->markTestSkipped('OpenSSL cannot make a key here');
        }
        openssl_pkey_export($key, $privatePem, null, $options);
        $email = 'sargam-'.Str::random(8).'@demo.iam.gserviceaccount.com';
        $keyFile = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($keyFile, json_encode(['project_id' => 'sargam-demo', 'client_email' => $email, 'private_key' => $privatePem]));
        $this->beforeApplicationDestroyed(fn () => @unlink($keyFile));
        config(['services.fcm.credentials' => $keyFile]);
        Cache::forget('fcm_access_token:'.md5($email));

        return openssl_pkey_get_details($key)['key'];
    }

    public function test_a_phone_registers_its_token_on_its_own_sign_in_and_hands_it_over_to_the_next_account(): void
    {
        [$first, $second] = $this->users();
        $recaller = Auth::guard()->getRecallerName();
        [$firstCookie, $firstRow] = $this->phone($first);
        [, $firstOtherPhone] = $this->phone($first);

        $this->withHeader('User-Agent', self::APP_UA)->withCredentials()->withCookie($recaller, $firstCookie)
            ->postJson(route('app.api.push-token'), ['push_token' => self::PHONE_TOKEN])
            ->assertOk()->assertJson(['registered' => true]);

        $this->assertSame(self::PHONE_TOKEN, $this->pushTokenOf($firstRow));
        $this->assertNull($this->pushTokenOf($firstOtherPhone), 'only this phone');

        // The same phone, now signed in as someone else: the first account stops getting its pushes.
        Auth::forgetGuards();
        $this->flushSession();
        [$secondCookie, $secondRow] = $this->phone($second);
        $this->withHeader('User-Agent', self::APP_UA)->withCredentials()->withCookie($recaller, $secondCookie)
            ->postJson(route('app.api.push-token'), ['push_token' => self::PHONE_TOKEN])->assertOk();

        $this->assertSame(self::PHONE_TOKEN, $this->pushTokenOf($secondRow));
        $this->assertNull($this->pushTokenOf($firstRow));
    }

    public function test_a_browser_sign_in_registers_nothing_and_a_malformed_token_is_refused(): void
    {
        [$user] = $this->users();

        $this->actingAs($user)->postJson(route('app.api.push-token'), ['push_token' => self::PHONE_TOKEN])
            ->assertStatus(409)->assertJson(['registered' => false]);
        $this->actingAs($user)->postJson(route('app.api.push-token'), ['push_token' => 'bad token <x>'])
            ->assertStatus(422);
        Auth::forgetGuards();
        $this->flushSession();
        $this->postJson(route('app.api.push-token'), ['push_token' => self::PHONE_TOKEN])->assertUnauthorized();
    }

    public function test_signing_out_ends_the_phones_pushes(): void
    {
        [$user] = $this->users();
        [$cookie, $row] = $this->phone($user, 0, self::PHONE_TOKEN);

        $this->withHeader('User-Agent', self::APP_UA)->withCookie(Auth::guard()->getRecallerName(), $cookie)
            ->get(route('get.logout'));

        $this->assertFalse(DB::table(DeviceSessionGuard::TABLE)->where('token', $row)->exists());
    }

    public function test_a_notification_is_pushed_privately_to_the_receivers_signed_in_phones_only(): void
    {
        [$receiver, $someoneElse] = $this->users();
        $publicKey = $this->configureFcm();
        $this->phone($receiver, 0, 'receiverPhone_1234567890');
        [, $gone] = $this->phone($receiver, 0, 'uninstalledPhone_1234567890');
        $this->phone($receiver, SargamApp::REMEMBER_MINUTES + 5, 'expiredSignIn_1234567890');
        $this->phone($someoneElse, 0, 'someoneElsesPhone_1234567890');

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'access-1', 'expires_in' => 3599]),
            'fcm.googleapis.com/*' => fn (Request $request) => $request['message']['token'] === 'uninstalledPhone_1234567890'
                ? Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                : Http::response(['name' => 'projects/sargam-demo/messages/1']),
        ]);

        app(PushService::class)->send([(int) $receiver->user_id], '<b>New memo</b>', "Please reply by Friday\u{2060}MESS_COMBINED_RECEIPT\x1F{\"id\":1}");

        // The access token comes from a JWT signed with the service account's key.
        Http::assertSent(function (Request $request) use ($publicKey) {
            if (! str_contains($request->url(), 'oauth2.googleapis.com')) {
                return false;
            }
            [$header, $claims, $signature] = explode('.', $request['assertion']);
            $decode = fn ($s) => base64_decode(strtr($s, '-_', '+/'));

            return openssl_verify("$header.$claims", $decode($signature), $publicKey, OPENSSL_ALGO_SHA256) === 1
                && json_decode($decode($claims), true)['scope'] === 'https://www.googleapis.com/auth/firebase.messaging';
        });

        $sentTo = Http::recorded()->map(fn ($pair) => $pair[0])
            ->filter(fn (Request $r) => str_contains($r->url(), 'fcm.googleapis.com/v1/projects/sargam-demo/messages:send'))
            ->each(function (Request $r) {
                $this->assertSame('Bearer access-1', $r->header('Authorization')[0]);
                $this->assertSame(['title' => 'New memo', 'body' => 'Please reply by Friday'], $r['message']['notification']);
                $this->assertSame('PRIVATE', $r['message']['android']['notification']['visibility']);
                $this->assertSame(['route' => '/app#alerts'], $r['message']['data']);
            })
            ->map(fn (Request $r) => $r['message']['token'])->sort()->values()->all();

        $this->assertSame(['receiverPhone_1234567890', 'uninstalledPhone_1234567890'], $sentTo, 'not the expired sign-in, not someone else');
        $this->assertNull($this->pushTokenOf($gone), 'an uninstalled app\'s token is dropped');
    }

    public function test_nothing_is_sent_while_fcm_is_not_configured(): void
    {
        [$receiver] = $this->users();
        config(['services.fcm.credentials' => null]);
        $this->phone($receiver, 0, 'receiverPhone_1234567890');
        Http::fake();

        app(NotificationService::class)->create((int) $receiver->user_id, 'notice', 'Notice', 1, 'Title', 'Body');
        app()->terminate();

        Http::assertNothingSent();
    }

    public function test_a_send_fcm_refuses_is_logged_and_keeps_the_token(): void
    {
        [$receiver] = $this->users();
        $this->configureFcm();
        [, $row] = $this->phone($receiver, 0, 'receiverPhone_1234567890');
        Log::spy();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'access-1']),
            'fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'PERMISSION_DENIED']], 403),
        ]);

        app(PushService::class)->send([(int) $receiver->user_id], 'Title', 'Body');

        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message) => str_contains($message, 'FCM answered 403'));
        $this->assertSame('receiverPhone_1234567890', $this->pushTokenOf($row), 'only a 404 drops a token');
    }

    public function test_creating_a_notification_pushes_it_after_the_response(): void
    {
        [$receiver, $other] = $this->users();
        $this->configureFcm();
        $this->phone($receiver, 0, 'receiverPhone_1234567890');
        $this->phone($other, 0, 'otherPhone_1234567890');
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'access-1']),
            'fcm.googleapis.com/*' => Http::response(['name' => 'm/1']),
        ]);

        // As DatabaseTransactions does: the test's own transaction stands in for none, so
        // DB::afterCommit() runs at once, as it would for a notification saved outside one.
        $transactions = $this->app->make('db.transactions');
        $transactions->callbacksShouldIgnore($transactions->getTransactions()->first());

        $title = 'Title '.Str::random(8);
        app(NotificationService::class)->createMultiple([(int) $receiver->user_id, (int) $other->user_id], 'notice', 'Notice', 1, $title, 'Body');
        Http::assertNothingSent();   // not while the page is still being built

        app()->terminate();

        // Each phone gets its own receiver's notification, so a tap opens that one.
        $pkOf = fn (User $u) => (string) DB::table('notifications')->where('title', $title)->where('receiver_user_id', $u->user_id)->value('pk');
        $sent = Http::recorded()->map(fn ($pair) => $pair[0])->filter(fn (Request $r) => str_contains($r->url(), 'fcm.googleapis.com'))
            ->mapWithKeys(fn (Request $r) => [$r['message']['token'] => $r['message']['data']])->all();
        $this->assertSame(['route' => '/app#alerts', 'notification_id' => $pkOf($receiver)], $sent['receiverPhone_1234567890']);
        $this->assertSame(['route' => '/app#alerts', 'notification_id' => $pkOf($other)], $sent['otherPhone_1234567890']);
        $this->assertNotSame($sent['receiverPhone_1234567890']['notification_id'], $sent['otherPhone_1234567890']['notification_id']);
    }

    public function test_a_single_notification_carries_its_id(): void
    {
        [$receiver] = $this->users();
        $this->configureFcm();
        $this->phone($receiver, 0, 'receiverPhone_1234567890');
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'access-1']),
            'fcm.googleapis.com/*' => Http::response(['name' => 'm/1']),
        ]);
        $transactions = $this->app->make('db.transactions');
        $transactions->callbacksShouldIgnore($transactions->getTransactions()->first());

        $notification = app(NotificationService::class)->create((int) $receiver->user_id, 'notice', 'Notice', 1, 'Title', 'Body');
        app()->terminate();

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'fcm.googleapis.com')
            && $r['message']['data'] === ['route' => '/app#alerts', 'notification_id' => (string) $notification->pk]);
    }

    public function test_a_notification_rolled_back_with_its_transaction_is_not_pushed(): void
    {
        [$receiver] = $this->users();
        $this->configureFcm();
        $this->phone($receiver, 0, 'receiverPhone_1234567890');
        Http::fake();
        $transactions = $this->app->make('db.transactions');
        $transactions->callbacksShouldIgnore($transactions->getTransactions()->first());

        DB::beginTransaction();
        app(NotificationService::class)->create((int) $receiver->user_id, 'notice', 'Notice', 1, 'Title', 'Body');
        DB::rollBack();
        app()->terminate();

        Http::assertNothingSent();
    }
}
