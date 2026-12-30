<?php

return [
    'name' => 'OtsMessMenu',

    /*
     * When each meal is over: students can rate it from this time until midnight.
     * 24-hour time, "HH:MM", India time. Every meal needs a time.
     * After a change run "php artisan config:clear" (or config:cache if the server caches config).
     */
    'feedback_opens_at' => [
        'Breakfast' => '08:30',
        'Morning' => '12:15',
        'Lunch' => '14:00',
        'Evening' => '17:00',
        'Dinner' => '21:00',
    ],
];
