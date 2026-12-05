<?php

namespace Tests\Unit;

use App\Services\Gyan\GyanActivationService;
use App\Services\Gyan\GyanPasswordVault;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

class GyanActivationTest extends TestCase
{
    private Container $container;

    protected function setUp(): void
    {
        parent::setUp();

        $this->container = new Container();
        Container::setInstance($this->container);
        $this->container->instance('config', new Repository([
            'gyan' => [
                'enabled' => true,
                'container_dn' => 'OU=POC,DC=example,DC=test',
                'upn_suffix' => null,
                'allowed_categories' => ['S', 'T'],
                'only_prefix' => '',
                'marker' => 'SARGAM-GYAN',
                'password_key' => GyanPasswordVault::generateKey(),
                'max_attempts' => 5,
                'decay_minutes' => 15,
            ],
            'ldap_poc' => ['connection' => ['port' => 636, 'use_ssl' => true, 'use_tls' => false, 'timeout' => 10]],
            'ldap' => ['connections' => ['default' => ['settings' => [
                'hosts' => ['dc'], 'port' => 389, 'use_ssl' => false, 'use_tls' => false,
                'base_dn' => 'DC=example,DC=test', 'account_suffix' => '@example.test',
                'username' => 'login@example.test', 'password' => 'login-secret',
            ]]]],
        ]));
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
        parent::tearDown();
    }

    private function service(): GyanActivationService
    {
        return $this->container->make(GyanActivationService::class);
    }

    private function user(array $overrides = []): object
    {
        return (object) array_merge([
            'pk' => 1, 'user_name' => 'erppoc.fc01', 'first_name' => 'Gyan', 'last_name' => 'Test01',
            'email_id' => 'erppoc.fc01@example.invalid', 'user_category' => 'T', 'Active_inactive' => 1,
        ], $overrides);
    }

    /* ---------------- password vault ---------------- */

    public function test_vault_round_trips_and_never_stores_plain_text(): void
    {
        $vault = new GyanPasswordVault(GyanPasswordVault::generateKey());
        $enc = $vault->encrypt('Gy@Secret12x');

        $this->assertStringNotContainsString('Gy@Secret12x', $enc);
        $this->assertSame('Gy@Secret12x', $vault->decrypt($enc));
    }

    public function test_vault_with_another_key_cannot_read_the_password(): void
    {
        $enc = (new GyanPasswordVault(GyanPasswordVault::generateKey()))->encrypt('Gy@Secret12x');

        $this->expectException(\Illuminate\Contracts\Encryption\DecryptException::class);
        (new GyanPasswordVault(GyanPasswordVault::generateKey()))->decrypt($enc);
    }

    public function test_vault_without_a_valid_key_is_not_configured(): void
    {
        $this->assertFalse((new GyanPasswordVault(''))->isConfigured());
        $this->assertFalse((new GyanPasswordVault('base64:dG9vLXNob3J0'))->isConfigured());
        $this->assertTrue((new GyanPasswordVault(GyanPasswordVault::generateKey()))->isConfigured());
    }

    /* ---------------- configuration guard ---------------- */

    public function test_activation_refuses_to_run_without_a_password_key(): void
    {
        $this->container->make('config')->set('gyan.password_key', '');

        $problems = $this->service()->configurationProblems();
        $this->assertNotEmpty(array_filter($problems, fn ($p) => str_contains($p, 'GYAN_PASSWORD_KEY')));
    }

    public function test_password_storage_does_not_depend_on_ldap(): void
    {
        // Missing LDAP settings block the directory step only, so a verified
        // user's password is still stored (check user -> store -> create in AD).
        $this->container->make('config')->set('gyan.container_dn', '');
        $service = $this->service();

        $this->assertSame([], $service->storageProblems());
        $this->assertNotEmpty($service->directoryProblems());
    }

    public function test_activation_refuses_plain_ldap(): void
    {
        $this->container->make('config')->set('ldap_poc.connection.use_ssl', false);

        $problems = $this->service()->configurationProblems();
        $this->assertNotEmpty(array_filter($problems, fn ($p) => str_contains($p, 'LDAPS is required')));
    }

    public function test_container_outside_base_dn_is_refused(): void
    {
        $this->container->make('config')->set('gyan.container_dn', 'OU=X,DC=other,DC=test');

        $problems = $this->service()->configurationProblems();
        $this->assertNotEmpty(array_filter($problems, fn ($p) => str_contains($p, 'inside the LDAP base DN')));
    }

    /* ---------------- eligibility ---------------- */

    public function test_active_user_in_an_allowed_category_is_eligible(): void
    {
        $this->assertTrue($this->service()->isEligible($this->user()));
    }

    public function test_inactive_user_is_not_eligible(): void
    {
        $this->assertFalse($this->service()->isEligible($this->user(['Active_inactive' => 0])));
    }

    public function test_category_not_allowed_is_not_eligible(): void
    {
        $this->assertFalse($this->service()->isEligible($this->user(['user_category' => 'E'])));
    }

    public function test_only_prefix_restricts_who_may_activate(): void
    {
        $this->container->make('config')->set('gyan.only_prefix', 'erppoc.fc');
        $service = $this->service();

        $this->assertTrue($service->isEligible($this->user()));
        $this->assertFalse($service->isEligible($this->user(['user_name' => 'realtrainee'])));
    }

    /* ---------------- profile checks ---------------- */

    public function test_complete_profile_has_no_problems(): void
    {
        $this->assertSame([], GyanActivationService::profileProblems($this->user()));
    }

    public function test_missing_first_name_and_email_are_reported(): void
    {
        $problems = GyanActivationService::profileProblems($this->user(['first_name' => '', 'last_name' => ' ', 'email_id' => 'not-an-email']));

        $this->assertCount(2, $problems);
    }

    public function test_single_name_user_without_last_name_can_activate(): void
    {
        $this->assertSame([], GyanActivationService::profileProblems($this->user(['last_name' => null])));
        $this->assertSame([], GyanActivationService::profileProblems($this->user(['last_name' => '  '])));
    }

    public function test_missing_last_name_is_left_out_of_the_directory_account(): void
    {
        $attrs = GyanActivationService::directoryAttributes(
            $this->user(['first_name' => 'ANSHIKA', 'last_name' => null]), 'anshika_irs@example.test', 'test'
        );

        $this->assertArrayNotHasKey('sn', $attrs);
        $this->assertSame('ANSHIKA', $attrs['givenName']);
        $this->assertSame('ANSHIKA', $attrs['displayName']);
        $this->assertNotContains('', $attrs, 'no attribute may be sent with an empty value');
    }

    public function test_full_name_is_sent_when_both_parts_exist(): void
    {
        $attrs = GyanActivationService::directoryAttributes($this->user(), 'erppoc.fc01@example.test', 'test');

        $this->assertSame('Gyan', $attrs['givenName']);
        $this->assertSame('Test01', $attrs['sn']);
        $this->assertSame('Gyan Test01', $attrs['displayName']);
    }

    public function test_username_longer_than_20_is_reported(): void
    {
        $problems = GyanActivationService::profileProblems($this->user(['user_name' => 'a_very_long_username_123']));

        $this->assertNotEmpty($problems);
    }
}
