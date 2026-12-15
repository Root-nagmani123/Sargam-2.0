<?php

/*
|--------------------------------------------------------------------------
| "Activate your Gyan account" — self-service AD account creation
|--------------------------------------------------------------------------
|
| A user proves who they are with their ERP username + password (checked
| against user_credentials.jbp_password); the same request creates their
| Active Directory account with that username, name, e-mail and password.
|
| Directory writes reuse the LDAPS connection and service account from
| config/ldap_poc.php ('connection'), which was validated on preprod.
|
| Off unless GYAN_ACTIVATION_ENABLED=true.
|
*/

return [

    'enabled' => (bool) env('GYAN_ACTIVATION_ENABLED', false),

    // OU the accounts are created in. Required — no fallback. The service
    // account must have "create/delete user, reset password" delegated here.
    // Test: OU=ERP-LDAP-POC,OU=LBSNAA,DC=lbsnaa,DC=gov,DC=in
    'container_dn' => env('GYAN_LDAP_CONTAINER_DN'),

    // userPrincipalName suffix; falls back to LDAP_ACCOUNT_SUFFIX.
    'upn_suffix' => env('GYAN_UPN_SUFFIX'),

    // user_credentials.user_category values allowed to activate.
    // 'S' = officer trainees. Test rows use 'T' (no other code reads it).
    'allowed_categories' => array_values(array_filter(array_map('trim',
        explode(',', (string) env('GYAN_ACTIVATION_CATEGORIES', 'S'))))),

    // Optional: while testing, only usernames starting with this prefix may
    // activate (e.g. "erppoc.fc"). Empty = no restriction.
    'only_prefix' => (string) env('GYAN_ACTIVATION_ONLY_PREFIX', ''),

    // Written into each created account's description; cleanup refuses any
    // account that does not carry it.
    'marker' => 'SARGAM-GYAN',

    /*
    | The activation password is stored ENCRYPTED (AES-256-GCM) in
    | ldap_user_sync.password_enc with this key — never in plain text, and
    | never with APP_KEY. Generate one with:  php artisan gyan:key
    | Activation refuses to run without it, so a password is never silently
    | left unstored.
    */
    'password_key' => env('GYAN_PASSWORD_KEY'),

    // Failed attempts allowed per username+IP before a cool-down (minutes).
    'max_attempts' => (int) env('GYAN_ACTIVATION_MAX_ATTEMPTS', 5),
    'decay_minutes' => (int) env('GYAN_ACTIVATION_DECAY_MINUTES', 15),

];
