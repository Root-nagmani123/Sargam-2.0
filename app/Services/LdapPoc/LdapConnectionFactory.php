<?php

namespace App\Services\LdapPoc;

use Adldap\Connections\Ldap;
use Adldap\Connections\Provider;

/**
 * Builds the LDAPS connection used for directory WRITES (the POC page and Gyan
 * account activation): the login connection's settings from config/ldap.php
 * with the ldap_poc.connection overrides applied — LDAPS host/port, the CA
 * certificate, and the dedicated service account the AD team delegated user
 * management to.
 *
 * Every call returns a NEW Adldap Provider, so the shared provider behind
 * Adldap::auth() in LoginController is never re-bound or modified.
 */
class LdapConnectionFactory
{
    private array $overrides;
    private array $loginSettings;

    public function __construct()
    {
        $this->overrides = (array) config('ldap_poc.connection', []);
        $this->loginSettings = (array) config('ldap.connections.default.settings', []);
    }

    /** The login connection's settings, with the write-connection overrides applied. */
    public function settings(): array
    {
        $s = $this->loginSettings;
        $o = $this->overrides;

        if (trim((string) ($o['hosts'] ?? '')) !== '') {
            $s['hosts'] = preg_split('/\s+/', trim($o['hosts']));
        }
        if (($o['port'] ?? null) !== null && $o['port'] !== '') {
            $s['port'] = (int) $o['port'];
        }
        foreach (['use_ssl', 'use_tls'] as $key) {
            if (($o[$key] ?? null) !== null && $o[$key] !== '') {
                $s[$key] = filter_var($o[$key], FILTER_VALIDATE_BOOLEAN);
            }
        }
        if (trim((string) ($o['username'] ?? '')) !== '') {
            $s['username'] = trim($o['username']);
            $s['password'] = (string) ($o['password'] ?? '');
        }
        $s['timeout'] = max(1, (int) ($o['timeout'] ?? 10));

        return $s;
    }

    public function caCertPath(): ?string
    {
        $path = trim((string) ($this->overrides['ca_cert'] ?? ''));

        return $path === '' ? null : $path;
    }

    /** Secrets to scrub from any exception text before it is shown or logged. */
    public function secrets(): array
    {
        return array_values(array_filter([
            (string) ($this->loginSettings['password'] ?? ''),
            (string) ($this->overrides['password'] ?? ''),
        ], fn ($s) => $s !== ''));
    }

    /**
     * Point OpenLDAP at the CA for LDAPS and require a valid certificate.
     *
     * Set globally (null link) because this PHP build has no
     * LDAP_OPT_X_TLS_NEWCTX, so per-connection TLS options set after
     * ldap_connect() are not guaranteed to be honoured. The global only adds
     * trust in this CA for this PHP process; the login connection is plain
     * LDAP and does not use TLS. Without LDAP_POC_CA_CERT the system
     * ldap.conf (TLS_CACERT) applies.
     */
    public function applyTlsTrust(): void
    {
        $settings = $this->settings();
        if (empty($settings['use_ssl']) && empty($settings['use_tls'])) {
            return;
        }

        @ldap_set_option(null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_DEMAND);

        if ($ca = $this->caCertPath()) {
            @ldap_set_option(null, LDAP_OPT_X_TLS_CACERTFILE, $ca);
        }
    }

    /** A new, not-yet-bound Provider. Call ->connect() to bind as the service account. */
    public function make(string $name): Provider
    {
        $this->applyTlsTrust();

        return new Provider($this->settings(), new Ldap($name));
    }
}
