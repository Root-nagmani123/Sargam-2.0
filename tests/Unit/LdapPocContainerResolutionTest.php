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
}
