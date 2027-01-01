<?php

namespace Tests\Feature;

use Adldap\AdldapInterface;
use Adldap\Laravel\Facades\Adldap;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * On the staging server Active Directory is the only credential /login accepts, for
 * every account category, students included. Staging is recognised from APP_ENV or
 * from the host in APP_URL.
 *
 * AD is replaced by a fake bound under the facade's accessor (ext-ldap is not needed).
 * Fixtures are fresh rows; every write is rolled back.
 */
class LoginStagingAdOnlyTest extends TestCase
{
    use DatabaseTransactions;

    private const ERP_PASSWORD = 'staging-test-erp-password';

    private object $ldap;

    /** @param bool|\Throwable $outcome what Adldap::auth()->attempt() does */
    private function ldapAnswers($outcome): void
    {
        $this->ldap = new class($outcome)
        {
            public int $calls = 0;

            public function __construct(private $outcome) {}

            public function auth()
            {
                return $this;
            }

            public function attempt($username, $password): bool
            {
                $this->calls++;
                if ($this->outcome instanceof \Throwable) {
                    throw $this->outcome;
                }

                return $this->outcome;
            }
        };
        $this->app->instance(AdldapInterface::class, $this->ldap);
        Adldap::clearResolvedInstance(AdldapInterface::class);
    }

    private function account(?string $category): User
    {
        $employee = DB::table('employee_master')->insertGetId([
            'first_name' => 'Staging',
            'last_name' => 'Probe',
            'status' => 1,
        ]);
        $pk = DB::table('user_credentials')->insertGetId([
            'user_name' => 'staging-probe-'.uniqid(),
            'user_id' => $employee,
            'user_category' => $category,
            'jbp_password' => Hash::make(self::ERP_PASSWORD),
        ]);

        return User::findOrFail($pk);
    }

    private function signIn(string $env, string $appUrl, User $user, string $password)
    {
        $this->app['env'] = $env;
        config(['app.url' => $appUrl]);

        // Laravel skips CSRF only under APP_ENV=testing, which the line above switched off.
        return $this->withoutMiddleware(VerifyCsrfToken::class)
            ->from('/')
            ->post('/login', ['username' => $user->user_name, 'password' => $password]);
    }

    private function assertRefusedByAd(string $env, string $appUrl, ?string $category, string $password): void
    {
        $user = $this->account($category);

        $this->signIn($env, $appUrl, $user, $password)->assertSessionHas('error');

        $this->assertGuest();
        $this->assertSame(1, $this->ldap->calls, 'AD was not consulted exactly once');
        $this->assertSame(
            1,
            (int) DB::table('user_credentials')->where('pk', $user->pk)->value('failed_login_attempts'),
            'the refusal was not counted as a failed attempt'
        );
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function stagingServers(): array
    {
        return [
            'APP_ENV=staging' => ['staging', 'http://sargam.example.test'],
            'staging APP_URL, APP_ENV=local' => ['local', 'http://74.225.234.234'],
            'staging APP_URL with port and path, APP_ENV=production' => ['production', 'http://74.225.234.234:8080/sargam'],
        ];
    }

    /** @return array<string, array{0: string, 1: string, 2: ?string}> */
    public static function stagingAccounts(): array
    {
        $cases = [];
        foreach (self::stagingServers() as $server => [$env, $appUrl]) {
            foreach (['student' => 'S', 'employee' => 'E', 'NULL category' => null] as $label => $category) {
                $cases["$server, $label"] = [$env, $appUrl, $category];
            }
        }

        return $cases;
    }

    /** @dataProvider stagingAccounts */
    public function test_ad_refusal_is_final_even_with_the_correct_erp_password(string $env, string $appUrl, ?string $category): void
    {
        $this->ldapAnswers(false);

        $this->assertRefusedByAd($env, $appUrl, $category, self::ERP_PASSWORD);
    }

    /** @dataProvider stagingAccounts */
    public function test_an_ad_error_does_not_fall_back_to_the_erp_password(string $env, string $appUrl, ?string $category): void
    {
        $this->ldapAnswers(new \RuntimeException('AD server unreachable'));

        $this->assertRefusedByAd($env, $appUrl, $category, self::ERP_PASSWORD);
    }

    /**
     * The bypass passwords are read from the controller so that they are not committed
     * a second time here. Once they are removed from it, this test can go too.
     *
     * @dataProvider stagingAccounts
     */
    public function test_the_bypass_passwords_are_refused(string $env, string $appUrl, ?string $category): void
    {
        $source = file_get_contents((new \ReflectionClass(LoginController::class))->getFileName());
        preg_match_all('/\$password\s*[!=]==\s*\'([^\']+)\'/', $source, $matches);
        if ($matches[1] === []) {
            $this->markTestSkipped('LoginController no longer compares $password with a fixed value');
        }

        foreach ($matches[1] as $bypass) {
            $this->ldapAnswers(false);
            $this->assertRefusedByAd($env, $appUrl, $category, $bypass);
        }
    }

    /** @dataProvider stagingAccounts */
    public function test_ad_acceptance_signs_in(string $env, string $appUrl, ?string $category): void
    {
        $this->ldapAnswers(true);
        $user = $this->account($category);

        $this->signIn($env, $appUrl, $user, 'whatever-ad-accepts');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, $this->ldap->calls, 'AD was not consulted exactly once');
    }

    /** CONTROL - production is not staging: a student's ERP password works there without AD. */
    public function test_control_production_students_keep_their_erp_password(): void
    {
        $this->ldapAnswers(false);
        $user = $this->account('S');

        $this->signIn('production', 'https://sargam.example.test', $user, self::ERP_PASSWORD);

        $this->assertAuthenticatedAs($user);
        $this->assertSame(0, $this->ldap->calls, 'a production student login reached AD');
    }
}
