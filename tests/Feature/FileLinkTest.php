<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\FileLink;
use Illuminate\Support\Facades\Auth;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Android app file links (App\Support\FileLink, ApplyFileLink, FileLinkController):
 * the app opens files in the phone's browser, which has no session, through a
 * short-lived link that serves exactly one URL as the user who asked for it.
 */
class FileLinkTest extends TestCase
{
    use RollsBackAgainstAppDatabase {
        setUp as rollbackSetUp;
    }

    private const PROBE = '/__test/file-link/export';

    protected function setUp(): void
    {
        $this->rollbackSetUp();

        Route::middleware(['web', 'auth'])->get(self::PROBE, fn () => response()->json([
            'user' => Auth::id(),
            'roles' => session('user_roles'),
            'query' => request()->query(),
            'full_url' => request()->fullUrl(),
        ]));
        // Routes whose address names no file: only what they return decides.
        Route::middleware(['web', 'auth'])->get('/__test/file-link/page', fn () => response('<!doctype html><p>a page</p>'));
        Route::middleware(['web', 'auth'])->get('/__test/file-link/data', fn () => response()->json(['user' => Auth::id()]));
        Route::middleware(['web', 'auth'])->get('/__test/file-link/report', fn () => response('%PDF-1.4', 200, ['Content-Type' => 'application/pdf']));
    }

    private function anyUser(): User
    {
        $user = User::query()->orderBy('pk')->first();
        if (! $user) {
            $this->markTestSkipped('no user rows');
        }

        return $user;
    }

    /** The app session that issued the last link, stored where ApplyFileLink looks it up. */
    private ?Store $issuer = null;

    /** A link for $path/$query carrying a signed-in session for $user. */
    private function linkFor(User $user, string $path, array $query, array $session = []): string
    {
        $this->issuer = new Store('issuer', $this->app['session']->driver()->getHandler());
        $this->issuer->start();
        $this->issuer->put([Auth::guard()->getName() => $user->pk] + $session);
        $this->issuer->save();

        $token = FileLink::issue($path, $query, $this->issuer);
        Auth::forgetGuards(); // the next request arrives like the phone's browser: nobody signed in

        return $token;
    }

    public function test_issuing_a_link_needs_a_signed_in_user(): void
    {
        $this->postJson(route('file-link.store'), ['url' => url('/admin/notice/1/attachment')])
            ->assertUnauthorized();
    }

    public function test_only_this_sites_file_urls_get_a_link(): void
    {
        $this->as($this->anyUser(), []);

        $this->postJson(route('file-link.store'), ['url' => 'https://example.org/admin/report.pdf'])->assertStatus(422);
        $this->postJson(route('file-link.store'), ['url' => url('/admin/dashboard')])->assertStatus(422);
        $this->postJson(route('file-link.store'), ['url' => url('/x/export?' . FileLink::PARAM . '=abc')])->assertStatus(422);
        $this->postJson(route('file-link.store'), ['url' => ['not', 'a', 'string']])->assertStatus(422);

        $response = $this->postJson(route('file-link.store'), ['url' => url('/admin/notice/1/attachment?x=1#top')])
            ->assertOk();
        $this->assertMatchesRegularExpression(
            '#/admin/notice/1/attachment\?x=1&' . FileLink::PARAM . '=[A-Za-z0-9]{48}$#',
            $response->json('url')
        );
    }

    public function test_a_link_serves_its_url_as_the_user_and_leaves_no_session_behind(): void
    {
        $user = $this->anyUser();
        $token = $this->linkFor($user, self::PROBE, ['month' => '5'], ['user_roles' => ['Student-OT']]);

        $response = $this->get(self::PROBE . '?month=5&' . FileLink::PARAM . '=' . $token)->assertOk();

        $this->assertSame((int) $user->pk, (int) $response->json('user'));
        $this->assertSame(['Student-OT'], $response->json('roles'));
        $this->assertSame(['month' => '5'], $response->json('query'), 'the token is hidden from the route');
        $this->assertStringNotContainsString(FileLink::PARAM, $response->json('full_url'));

        // The browser gets an empty throwaway session, never the app's cookie name.
        $response->assertCookieMissing(config('session.cookie'));
        $this->assertFalse(session()->has(Auth::guard()->getName()));
        $this->assertFalse(session()->has('user_roles'));
    }

    public function test_a_link_can_be_reopened_until_it_expires(): void
    {
        // Android's download handler requests the file again after the first hit.
        $token = $this->linkFor($this->anyUser(), self::PROBE, []);
        $this->get(self::PROBE . '?' . FileLink::PARAM . '=' . $token)->assertOk();

        Auth::forgetGuards();
        $this->get(self::PROBE . '?' . FileLink::PARAM . '=' . $token)->assertOk();

        Auth::forgetGuards();
        $this->travel(FileLink::TTL_MINUTES + 1)->minutes();
        $this->get(self::PROBE . '?' . FileLink::PARAM . '=' . $token)->assertStatus(410);
    }

    public function test_a_link_with_empty_or_padded_query_values_opens(): void
    {
        // The global middleware turns '' into null and trims; the link still matches.
        $token = $this->linkFor($this->anyUser(), self::PROBE, ['course_id' => '', 'name' => ' a ', 'format' => 'pdf']);

        $this->get(self::PROBE . '?course_id=&name=%20a%20&format=pdf&' . FileLink::PARAM . '=' . $token)->assertOk();
    }

    public function test_a_link_opens_nothing_but_its_own_url(): void
    {
        $token = $this->linkFor($this->anyUser(), self::PROBE, ['month' => '5']);

        $this->get(self::PROBE . '?month=6&' . FileLink::PARAM . '=' . $token)->assertStatus(410);
        $this->get(self::PROBE . '?' . FileLink::PARAM . '=' . $token)->assertStatus(410);
        $this->get(route('admin.dashboard', [], false) . '?month=5&' . FileLink::PARAM . '=' . $token)->assertStatus(410);
        $this->get(self::PROBE . '?month=5&' . FileLink::PARAM . '=not-a-real-token')->assertStatus(410);
    }

    public function test_a_link_serves_only_a_file_not_a_page_or_data_whatever_its_query_says(): void
    {
        $user = $this->anyUser();

        $token = $this->linkFor($user, '/__test/file-link/page', ['format' => 'pdf']);
        $this->get('/__test/file-link/page?format=pdf&' . FileLink::PARAM . '=' . $token)->assertStatus(410);

        $token = $this->linkFor($user, '/__test/file-link/data', ['export' => 'pdf']);
        $this->get('/__test/file-link/data?export=pdf&' . FileLink::PARAM . '=' . $token)->assertStatus(410);

        // A list exported by its query (?export=pdf) still downloads.
        $token = $this->linkFor($user, '/__test/file-link/report', ['export' => 'pdf']);
        $this->get('/__test/file-link/report?export=pdf&' . FileLink::PARAM . '=' . $token)
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_signing_out_ends_the_links_the_session_issued(): void
    {
        $token = $this->linkFor($this->anyUser(), self::PROBE, []);
        $this->get(self::PROBE . '?' . FileLink::PARAM . '=' . $token)->assertOk();

        // Every sign-out invalidates its session (LoginController, GET /logout).
        $this->issuer->invalidate();
        Auth::forgetGuards();
        $this->get(self::PROBE . '?' . FileLink::PARAM . '=' . $token)->assertStatus(410);
    }

    public function test_a_made_up_token_is_refused_even_alongside_a_signed_in_session(): void
    {
        // A copied cookie plus an invented token must not reach the route.
        $this->as($this->anyUser(), []);

        $this->get(self::PROBE . '?' . FileLink::PARAM . '=forged')->assertStatus(410);
    }

    public function test_the_app_script_is_only_sent_to_the_android_app(): void
    {
        $user = $this->anyUser();
        $marker = json_encode(route('file-link.store')); // as the script's @json writes it

        $browser = $this->as($user, [])->get(route('admin.dashboard'));
        if ($browser->status() !== 200) {
            $this->markTestSkipped('dashboard not reachable for the probe user');
        }
        $browser->assertDontSee($marker, false);

        // Start over so the session is not bound to the first request's User-Agent.
        $this->flushSession();
        $this->as($user, [])
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (Linux; Android 14; Pixel 8 Build/AP2A; wv) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36'])
            ->get(route('admin.dashboard'))
            ->assertSee($marker, false);
    }
}
