<?php

use App\Http\Middleware\EnsureRoleAdmin;

// Only what differs from the package's own config, which fills in the rest.
return [
    'route' => [
        'enabled' => true,

        // Logs hold personal data: Super Admin only.
        'attributes' => [
            'prefix' => 'log-viewer',
            'middleware' => ['web', 'auth', EnsureRoleAdmin::class],
        ],
    ],
];
