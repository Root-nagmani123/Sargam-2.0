<?php

namespace App\Services\Gyan;

use Adldap\Auth\BindException;
use Adldap\Connections\Ldap;
use Adldap\Utilities;
use App\Services\LdapPoc\LdapConnectionFactory;
use App\Services\LdapPoc\LdapPocErrorExplainer as E;
use App\Services\LdapPoc\LdapUserCreationTestService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * "Activate your Gyan account": the user proves who they are with their ERP
 * username + password (bcrypt check against user_credentials.jbp_password),
 * and the same request creates their Active Directory account with that
 * username, first/last name, e-mail and password.
 *
 * Directory steps are the ones validated on preprod by the LDAP POC:
 *   1. add the account DISABLED      2. set unicodePwd (LDAPS)
 *   3. enable (userAccountControl)   4. bind as the user to prove the login
 * If step 2 or 3 fails, the account created in step 1 is deleted again, so a
 * retry (e.g. after a password change) is not blocked by a half-made account.
 *
 * Order: verify the ERP user -> store the password ENCRYPTED (GyanPasswordVault,
 * own key; status "pending") -> create the AD account -> record the outcome.
 * The password is never logged and never stored in plain text.
 */
class GyanActivationService
{
    public const ACTIVATED = 'activated';
    public const ALREADY_ACTIVE = 'already_active';
    public const INVALID = 'invalid';
    public const THROTTLED = 'throttled';
    public const INCOMPLETE = 'incomplete_profile';
    public const EXISTS = 'exists_in_directory';
    public const PASSWORD_POLICY = 'password_policy';
    public const UNAVAILABLE = 'unavailable';

    private const UAC_DISABLED = '514'; // NORMAL_ACCOUNT | ACCOUNTDISABLE
    private const UAC_ENABLED = '512';  // NORMAL_ACCOUNT
    private const SAM_MAX_LENGTH = 20;

    private array $config;
    private string $baseDn;

    public function __construct(
        private LdapConnectionFactory $connections,
        private GyanPasswordVault $vault
    ) {
        $this->config = (array) config('gyan');
        $this->baseDn = trim((string) config('ldap.connections.default.settings.base_dn', ''));
    }

    /* =================================================================
     |  Configuration
     * ================================================================= */

    /** @return string[] blocking problems; empty when activation can run */
    public function configurationProblems(): array
    {
        return array_merge($this->storageProblems(), $this->directoryProblems());
    }

    /** What must hold to verify the user and store the password (step 1-2). */
    public function storageProblems(): array
    {
        $problems = [];

        if (! $this->vault->isConfigured()) {
            $problems[] = 'GYAN_PASSWORD_KEY is missing or invalid (run php artisan gyan:key).';
        }
        if (($this->config['allowed_categories'] ?? []) === []) {
            $problems[] = 'GYAN_ACTIVATION_CATEGORIES is empty.';
        }

        return $problems;
    }

    /** What must hold to create the directory account (step 3). */
    public function directoryProblems(): array
    {
        $problems = [];

        if (! extension_loaded('ldap')) {
            $problems[] = 'PHP ldap extension is not loaded.';
        }
        $container = trim((string) ($this->config['container_dn'] ?? ''));
        if ($container === '') {
            $problems[] = 'GYAN_LDAP_CONTAINER_DN is not set.';
        } elseif (! self::isStrictlyUnder($container, $this->baseDn)) {
            $problems[] = 'GYAN_LDAP_CONTAINER_DN must be inside the LDAP base DN.';
        }
        if (empty($this->connections->settings()['use_ssl'])) {
            $problems[] = 'LDAPS is required (LDAP_POC_PORT=636, LDAP_POC_USE_SSL=true).';
        }
        if ($this->upnSuffix() === '') {
            $problems[] = 'No UPN suffix (GYAN_UPN_SUFFIX or LDAP_ACCOUNT_SUFFIX).';
        }

        return $problems;
    }

    /* =================================================================
     |  Activation
     * ================================================================= */

    /**
     * @return array{result:string, message:string}
     */
    public function activate(string $username, #[\SensitiveParameter] string $password, string $ip): array
    {
        $username = strtolower(trim($username));
        $throttleKey = 'gyan-activate:'.sha1($username.'|'.$ip);
        $maxAttempts = max(1, (int) ($this->config['max_attempts'] ?? 5));

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $minutes = (int) ceil(RateLimiter::availableIn($throttleKey) / 60);

            return $this->respond(self::THROTTLED, $username, null, ['minutes' => max(1, $minutes)]);
        }

        if ($problems = $this->storageProblems()) {
            Log::error('Gyan activation not runnable', ['problems' => $problems]);

            return $this->respond(self::UNAVAILABLE, $username);
        }

        $user = DB::table('user_credentials')->where('user_name', $username)->first();

        if (! $user || ! $this->isEligible($user) || ! $this->passwordMatches($password, $user)) {
            RateLimiter::hit($throttleKey, max(1, (int) ($this->config['decay_minutes'] ?? 15)) * 60);

            return $this->respond(self::INVALID, $username);
        }
        RateLimiter::clear($throttleKey);

        $sync = DB::table('ldap_user_sync')->where('user_credentials_pk', $user->pk)->first();
        if ($sync && $sync->status === 'activated') {
            return $this->respond(self::ALREADY_ACTIVE, $username);
        }

        // Verified user: store the password (encrypted) BEFORE touching the
        // directory, so it is kept even if account creation fails below.
        try {
            $this->storePassword($user, $ip, $this->vault->encrypt($password));
        } catch (Throwable $e) {
            Log::error('Gyan activation: could not store the encrypted password', [
                'username' => $username, 'error' => $this->safe($e->getMessage()),
            ]);

            return $this->respond(self::UNAVAILABLE, $username, $user);
        }

        if ($missing = self::profileProblems($user)) {
            $this->record($user, $ip, 'failed', null, null, null, 'Incomplete ERP profile', implode('; ', $missing));

            return $this->respond(self::INCOMPLETE, $username, $user);
        }

        // Password is stored; the directory step needs LDAP configured.
        if ($problems = $this->directoryProblems()) {
            $this->record($user, $ip, 'failed', null, null, null, 'Directory not configured', implode(' ', $problems));

            return $this->respond(self::UNAVAILABLE, $username, $user);
        }

        return $this->provision($user, $password, $ip);
    }

    private function provision(object $user, #[\SensitiveParameter] string $password, string $ip): array
    {
        $username = strtolower(trim($user->user_name));
        $container = trim($this->config['container_dn']);
        $dn = 'CN='.ldap_escape($username, '', LDAP_ESCAPE_DN).','.$container;
        $upn = $username.'@'.$this->upnSuffix();

        try {
            $provider = $this->connections->make('gyan-activation');
            $provider->connect();
        } catch (BindException $e) {
            $d = $e->getDetailedError();
            $code = $d ? (int) $d->getErrorCode() : (int) $e->getCode();
            $this->recordLdapFailure($user, $ip, $code, in_array($code, [-1, 81, 91], true) ? E::STAGE_CONNECT : E::STAGE_BIND,
                $d?->getErrorMessage() ?? $this->safe($e->getMessage()), $d?->getDiagnosticMessage());

            return $this->respond(self::UNAVAILABLE, $username, $user);
        } catch (Throwable $e) {
            $this->record($user, $ip, 'failed', null, null, null, 'LDAP connection failure', $this->safe($e->getMessage()));

            return $this->respond(self::UNAVAILABLE, $username, $user);
        }

        $conn = $provider->getConnection();

        try {
            // Never overwrite or take over an existing directory account.
            $esc = fn ($v) => ldap_escape($v, '', LDAP_ESCAPE_FILTER);
            $existing = $this->search($conn, $this->baseDn,
                '(|(sAMAccountName='.$esc($username).')(userPrincipalName='.$esc($upn).'))', ['distinguishedname']);
            if ($existing === null) {
                $this->recordConnFailure($user, $ip, $conn, E::STAGE_DUPLICATE);

                return $this->respond(self::UNAVAILABLE, $username, $user);
            }
            if ($existing !== []) {
                $this->record($user, $ip, 'exists', $existing[0]['dn'] ?? null, null, null,
                    'Username already exists in the directory', 'Not created; an AD account with this sAMAccountName/UPN already exists.');

                return $this->respond(self::EXISTS, $username, $user);
            }

            // 1. Create disabled.
            if (! @$conn->add($dn, $this->attributes($user, $upn))) {
                $this->recordConnFailure($user, $ip, $conn, E::STAGE_CREATE);

                return $this->respond($conn->errNo() === 68 ? self::EXISTS : self::UNAVAILABLE, $username, $user);
            }
            $guid = $this->readGuid($conn, $dn);

            // 2. Password (same one the user just proved).
            if (! @$conn->modReplace($dn, ['unicodePwd' => Utilities::encodePassword($password)])) {
                $isPolicy = $this->isPasswordPolicyError($conn);
                $this->recordConnFailure($user, $ip, $conn, E::STAGE_PASSWORD);
                $this->rollback($conn, $dn);

                return $this->respond($isPolicy ? self::PASSWORD_POLICY : self::UNAVAILABLE, $username, $user);
            }

            // 3. Enable.
            if (! @$conn->modReplace($dn, ['userAccountControl' => self::UAC_ENABLED])) {
                $this->recordConnFailure($user, $ip, $conn, E::STAGE_ENABLE);
                $this->rollback($conn, $dn);

                return $this->respond(self::UNAVAILABLE, $username, $user);
            }
        } finally {
            try {
                @$conn->close();
            } catch (Throwable) {
            }
        }

        // 4. Prove the new account can log in (informational; replication can lag).
        $loginVerified = $this->verifyLogin($upn, $password);

        try {
            $this->record($user, $ip, 'activated', $dn, $guid, null, null,
                $loginVerified ? null : 'Created and enabled; the immediate test bind did not succeed (replication delay?).');
        } catch (Throwable $e) {
            // The AD account exists and works; only the ERP-side record failed.
            Log::critical('Gyan activation: AD account created but ldap_user_sync write failed', [
                'username' => $username, 'dn' => $dn, 'guid' => $guid, 'error' => $this->safe($e->getMessage()),
            ]);
        }

        return $this->respond(self::ACTIVATED, $username, $user);
    }

    /* =================================================================
     |  Rules (pure, unit-tested)
     * ================================================================= */

    /** @return string[] what is missing or invalid for the directory account */
    public static function profileProblems(object $user): array
    {
        $problems = [];
        $username = strtolower(trim((string) ($user->user_name ?? '')));

        if ($username === '' || strlen($username) > self::SAM_MAX_LENGTH
            || ! preg_match('/^[a-z0-9][a-z0-9._-]*[a-z0-9]$/', $username)) {
            $problems[] = 'username is not a valid directory name (max '.self::SAM_MAX_LENGTH.' chars, letters/digits/._-)';
        }
        if (trim((string) ($user->first_name ?? '')) === '') {
            $problems[] = 'first name is missing';
        }
        // Last name is optional: many trainees have a single name, and AD does
        // not require sn (it is simply left out — see directoryAttributes()).
        if (! filter_var(trim((string) ($user->email_id ?? '')), FILTER_VALIDATE_EMAIL)) {
            $problems[] = 'e-mail is missing or invalid';
        }

        return $problems;
    }

    public function isEligible(object $user): bool
    {
        if ((int) ($user->Active_inactive ?? 0) !== 1) {
            return false;
        }
        if (! in_array((string) ($user->user_category ?? ''), (array) $this->config['allowed_categories'], true)) {
            return false;
        }
        $prefix = strtolower(trim((string) ($this->config['only_prefix'] ?? '')));

        return $prefix === '' || str_starts_with(strtolower((string) $user->user_name), $prefix);
    }

    private function passwordMatches(#[\SensitiveParameter] string $password, object $user): bool
    {
        $hash = (string) ($user->jbp_password ?? '');
        if ($hash === '' || $password === '') {
            return false;
        }

        try {
            return Hash::check($password, $hash);
        } catch (Throwable) {
            return false; // not a bcrypt hash — the user must reset their password first
        }
    }

    /* =================================================================
     |  Test-account cleanup (used by `php artisan gyan:test-users --remove`)
     * ================================================================= */

    /**
     * Delete the AD account of a TEST user activated through this page. Same
     * safeguards as the POC cleanup: POC prefix, direct child of the container,
     * objectGUID recorded at activation, marker in description, no groups.
     *
     * @return string|null refusal/error reason, or null when deleted (or nothing to delete)
     */
    public function removeTestDirectoryAccount(object $sync): ?string
    {
        if (empty($sync->ldap_dn) || $sync->status !== 'activated') {
            return null; // nothing was created in AD for this row
        }

        $registryLike = ['username' => $sync->user_name, 'dn' => $sync->ldap_dn,
            'object_guid' => $sync->object_guid, 'deleted_at' => null];
        $prefix = (string) config('ldap_poc.username_prefix', 'erppoc');
        $container = (string) $this->config['container_dn'];
        $marker = (string) $this->config['marker'];

        if ($reason = LdapUserCreationTestService::deletionRefusalReason(
            $sync->user_name, $registryLike, null, $prefix, $container, $marker, false)) {
            return $reason;
        }

        try {
            $provider = $this->connections->make('gyan-cleanup');
            $provider->connect();
        } catch (Throwable $e) {
            return 'LDAP connection failed: '.$this->safe($e->getMessage());
        }
        $conn = $provider->getConnection();

        try {
            $entries = $this->search($conn, $this->baseDn,
                '(sAMAccountName='.ldap_escape($sync->user_name, '', LDAP_ESCAPE_FILTER).')',
                ['distinguishedname', 'objectguid', 'description', 'memberof', 'admincount', 'objectclass']);
            if ($entries === null) {
                return 'LDAP search failed (code '.$conn->errNo().').';
            }
            if ($entries === []) {
                return null; // already gone
            }
            $e = $entries[0];
            $guid = $this->values($e, 'objectguid')[0] ?? null;
            $ldapEntry = [
                'dn' => $e['dn'],
                'guid' => $guid ? Utilities::binaryGuidToString($guid) : null,
                'description' => implode(' ', $this->values($e, 'description')),
                'member_of' => $this->values($e, 'memberof'),
                'admin_count' => (int) ($this->values($e, 'admincount')[0] ?? 0),
                'object_classes' => $this->values($e, 'objectclass'),
            ];
            if ($reason = LdapUserCreationTestService::deletionRefusalReason(
                $sync->user_name, $registryLike, $ldapEntry, $prefix, $container, $marker, true)) {
                return $reason;
            }
            if (! @$conn->delete($ldapEntry['dn'])) {
                return 'LDAP delete failed (code '.$conn->errNo().').';
            }

            return null;
        } finally {
            try {
                @$conn->close();
            } catch (Throwable) {
            }
        }
    }

    /* =================================================================
     |  Helpers
     * ================================================================= */

    private function attributes(object $user, string $upn): array
    {
        return self::directoryAttributes(
            $user,
            $upn,
            $this->config['marker'].' - created by Sargam ERP Gyan activation on '.now()->toIso8601String()
                .' for ERP user pk '.$user->pk.'.'
        );
    }

    /**
     * AD attributes for a new (disabled) account. Empty optional values (e.g. a
     * missing last name) are left OUT — LDAP rejects an attribute with an
     * empty value, and AD does not require sn.
     */
    public static function directoryAttributes(object $user, string $upn, string $description): array
    {
        $first = trim((string) ($user->first_name ?? ''));
        $last = trim((string) ($user->last_name ?? ''));
        $username = strtolower(trim((string) $user->user_name));

        $attributes = [
            'objectClass' => ['top', 'person', 'organizationalPerson', 'user'],
            'cn' => $username,
            'sAMAccountName' => $username,
            'userPrincipalName' => $upn,
            'givenName' => $first,
            'sn' => $last,
            'displayName' => trim($first.' '.$last),
            'mail' => trim((string) ($user->email_id ?? '')),
            'description' => $description,
            'userAccountControl' => self::UAC_DISABLED,
        ];

        return array_filter($attributes, fn ($value) => $value !== '');
    }

    private function verifyLogin(string $upn, #[\SensitiveParameter] string $password): bool
    {
        try {
            $provider = $this->connections->make('gyan-verify');
            $provider->connect($upn, $password);
            @$provider->getConnection()->close();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function rollback(Ldap $conn, string $dn): void
    {
        if (! @$conn->delete($dn)) {
            Log::error('Gyan activation: could not remove half-created AD account', ['dn' => $dn, 'code' => $conn->errNo()]);
        }
    }

    private function isPasswordPolicyError(Ldap $conn): bool
    {
        $d = $conn->getDetailedError();
        $code = $d ? (int) $d->getErrorCode() : (int) $conn->errNo();
        $ad = E::extractAdErrorCode((string) $d?->getDiagnosticMessage());

        return $ad === '0000052D' || in_array($code, [19], true);
    }

    private function recordConnFailure(object $user, string $ip, Ldap $conn, string $stage): void
    {
        $d = $conn->getDetailedError();
        $this->recordLdapFailure($user, $ip, $d ? (int) $d->getErrorCode() : (int) $conn->errNo(), $stage,
            $d ? $d->getErrorMessage() : (string) $conn->getLastError(), $d?->getDiagnosticMessage());
    }

    private function recordLdapFailure(object $user, string $ip, int $code, string $stage, ?string $message, ?string $diagnostic): void
    {
        $x = E::explain($code, $stage, $diagnostic);
        $this->record($user, $ip, $code === 68 ? 'exists' : 'failed', null, null, $code, $x['category'],
            trim('['.$stage.'] '.$message.' '.($diagnostic ?? '').' — '.$x['fix']));
    }

    /**
     * First write of an attempt: the verified user's password, encrypted, with
     * status "pending". Counts the attempt; record() then sets the outcome.
     */
    private function storePassword(object $user, string $ip, string $passwordEnc): void
    {
        $now = now();
        $this->upsert($user, [
            'status' => 'pending',
            'password_enc' => $passwordEnc,
            'password_stored_at' => $now,
            'error_code' => null,
            'error_category' => null,
            'error_message' => null,
            'last_attempt_at' => $now,
            'last_attempt_ip' => $ip,
        ], true);
    }

    /** Outcome of an attempt. Never touches the stored password. */
    private function record(object $user, string $ip, string $status, ?string $dn, ?string $guid,
        ?int $code, ?string $category, ?string $message): void
    {
        $now = now();
        $fields = [
            'status' => $status,
            'ldap_dn' => $dn,
            'object_guid' => $guid,
            'error_code' => $code,
            'error_category' => $category,
            'error_message' => $message !== null ? mb_substr($message, 0, 2000) : null,
            'last_attempt_at' => $now,
            'last_attempt_ip' => $ip,
        ];
        if ($status === 'activated') {
            $fields['activated_at'] = $now;
        }

        $this->upsert($user, $fields, false);

        Log::info('Gyan activation', ['username' => strtolower(trim($user->user_name)), 'status' => $status,
            'code' => $code, 'category' => $category]);
    }

    private function upsert(object $user, array $fields, bool $countAttempt): void
    {
        $now = now();
        $fields += ['user_name' => strtolower(trim($user->user_name)), 'updated_at' => $now];

        $exists = DB::table('ldap_user_sync')->where('user_credentials_pk', $user->pk)->exists();
        if ($exists) {
            if ($countAttempt) {
                $fields['attempts'] = DB::raw('attempts + 1');
            }
            DB::table('ldap_user_sync')->where('user_credentials_pk', $user->pk)->update($fields);
        } else {
            DB::table('ldap_user_sync')->insert($fields + [
                'user_credentials_pk' => $user->pk, 'attempts' => 1, 'created_at' => $now,
            ]);
        }
    }

    /** User-facing outcome. Never reveals whether a username exists. */
    private function respond(string $result, string $username, ?object $user = null, array $ctx = []): array
    {
        $messages = [
            self::ACTIVATED => 'Your Gyan account has been activated. Sign in to Gyan with the same username and password.',
            self::ALREADY_ACTIVE => 'Your Gyan account is already active. Sign in to Gyan with your username and password.',
            self::INVALID => 'Invalid username or password.',
            self::THROTTLED => 'Too many attempts. Please try again in '.($ctx['minutes'] ?? 15).' minute(s).',
            self::INCOMPLETE => 'Your ERP profile is missing details needed for Gyan (name or e-mail). Please contact the ERP administrator.',
            self::EXISTS => 'A Gyan account with this username already exists. Please contact the IT helpdesk.',
            self::PASSWORD_POLICY => 'Your password does not meet the Gyan password rules. Please change your ERP password, then activate again.',
            self::UNAVAILABLE => 'Gyan activation is temporarily unavailable. Please try again later or contact the IT helpdesk.',
        ];

        return ['result' => $result, 'message' => $messages[$result] ?? $messages[self::UNAVAILABLE]];
    }

    /** @return array<int, array>|null entries, [] when none, null on LDAP error */
    private function search(Ldap $conn, string $base, string $filter, array $fields): ?array
    {
        $result = @$conn->search($base, $filter, $fields);
        if ($result === false) {
            return null;
        }
        $raw = @$conn->getEntries($result) ?: ['count' => 0];
        $out = [];
        for ($i = 0; $i < ($raw['count'] ?? 0); $i++) {
            if (isset($raw[$i]['dn'])) {
                $out[] = $raw[$i];
            }
        }

        return $out;
    }

    private function values(array $entry, string $attr): array
    {
        $v = $entry[strtolower($attr)] ?? [];
        unset($v['count']);

        return array_values($v);
    }

    private function readGuid(Ldap $conn, string $dn): ?string
    {
        $result = @$conn->read($dn, '(objectClass=*)', ['objectguid']);
        if ($result === false) {
            return null;
        }
        $raw = @$conn->getEntries($result) ?: [];
        $bin = $raw[0]['objectguid'][0] ?? null;

        return $bin ? Utilities::binaryGuidToString($bin) : null;
    }

    private function upnSuffix(): string
    {
        $suffix = (string) (($this->config['upn_suffix'] ?? null)
            ?: config('ldap.connections.default.settings.account_suffix', ''));

        return ltrim(trim($suffix), '@');
    }

    private function safe(string $message): string
    {
        foreach ($this->connections->secrets() as $secret) {
            $message = str_replace($secret, '[redacted]', $message);
        }

        return $message;
    }

    private static function isStrictlyUnder(string $dn, string $baseDn): bool
    {
        $n = fn ($v) => strtolower(preg_replace('/\s*,\s*/', ',', trim($v)));
        $dn = $n($dn);
        $base = $n($baseDn);

        return $base !== '' && str_ends_with($dn, ','.$base) && strlen($dn) > strlen($base) + 1;
    }
}
