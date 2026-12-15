<?php

namespace Tests\Unit;

use App\Services\LdapPoc\LdapPocRegistry;
use App\Services\LdapPoc\LdapUserCreationTestService;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

/**
 * LdapPocController type-hints LdapUserCreationTestService, so the container
 * must be able to build it (and the registry it depends on) with no explicit
 * bindings. A required scalar constructor argument made /admin/ldap-poc a 500
 * (BindingResolutionException) while every other test still passed.
 */
class LdapPocContainerResolutionTest extends TestCase
{
    private Container $container;

    protected function setUp(): void
    {
        parent::setUp();

        $this->container = new Container();
        Container::setInstance($this->container);
        $this->container->instance('config', new Repository([
            'ldap_poc' => [
                'registry_path' => sys_get_temp_dir().'/ldap-poc-test-registry.json',
                'username_prefix' => 'erppoc',
                'marker' => 'ERP-LDAP-POC',
                'connection' => ['timeout' => 10],
            ],
            'ldap' => ['connections' => ['default' => ['settings' => []]]],
        ]));
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
        parent::tearDown();
    }

    public function test_registry_resolves_with_the_configured_path(): void
    {
        $registry = $this->container->make(LdapPocRegistry::class);

        $this->assertInstanceOf(LdapPocRegistry::class, $registry);
    }

    public function test_service_resolves_from_the_container(): void
    {
        $this->assertInstanceOf(
            LdapUserCreationTestService::class,
            $this->container->make(LdapUserCreationTestService::class)
        );
    }

    /* -------- POC-only bind account and LDAPS-only rule -------- */

    private function serviceWith(array $connection): LdapUserCreationTestService
    {
        $config = $this->container->make('config');
        $config->set('ldap_poc.connection', $connection + ['timeout' => 10]);
        $config->set('ldap.connections.default.settings', [
            'hosts' => ['login-dc'], 'port' => 389, 'use_ssl' => false, 'use_tls' => false,
            'username' => 'login-bind@example.test', 'password' => 'login-secret',
            'base_dn' => 'DC=example,DC=test', 'account_suffix' => '@example.test',
        ]);
        $config->set('ldap_poc.container_dn', 'OU=POC,DC=example,DC=test');

        return $this->container->make(LdapUserCreationTestService::class);
    }

    private function settingsOf(LdapUserCreationTestService $service): array
    {
        $m = new \ReflectionMethod($service, 'connectionSettings');
        $m->setAccessible(true);

        return $m->invoke($service);
    }

    public function test_poc_bind_account_overrides_only_the_poc_connection(): void
    {
        $service = $this->serviceWith([
            'port' => 636, 'use_ssl' => true, 'use_tls' => false,
            'username' => 'poc-bind@example.test', 'password' => 'poc-secret',
        ]);

        $s = $this->settingsOf($service);
        $this->assertSame('poc-bind@example.test', $s['username']);
        $this->assertSame('poc-secret', $s['password']);

        // The login connection's config is untouched.
        $this->assertSame('login-bind@example.test', config('ldap.connections.default.settings.username'));
        $this->assertSame(389, config('ldap.connections.default.settings.port'));
    }

    public function test_without_a_poc_account_the_login_account_is_used(): void
    {
        $s = $this->settingsOf($this->serviceWith(['port' => 636, 'use_ssl' => true, 'use_tls' => false]));

        $this->assertSame('login-bind@example.test', $s['username']);
    }

    public function test_plain_ldap_is_refused(): void
    {
        $problems = $this->serviceWith(['port' => 389, 'use_ssl' => false, 'use_tls' => false])->configurationProblems();

        $this->assertNotEmpty(array_filter($problems, fn ($p) => str_contains($p, 'LDAPS is required')));
    }

    public function test_starttls_is_refused(): void
    {
        $problems = $this->serviceWith(['port' => 636, 'use_ssl' => true, 'use_tls' => true])->configurationProblems();

        $this->assertNotEmpty(array_filter($problems, fn ($p) => str_contains($p, 'StartTLS')));
    }

    public function test_poc_username_without_password_is_refused(): void
    {
        $problems = $this->serviceWith([
            'port' => 636, 'use_ssl' => true, 'use_tls' => false, 'username' => 'poc-bind@example.test',
        ])->configurationProblems();

        $this->assertNotEmpty(array_filter($problems, fn ($p) => str_contains($p, 'together')));
    }
}
