<?php

return [
    'name' => 'ECM',

    /*
     * OT dashboard ECM slide, display only (nothing is enforced by these):
     *  - drive_ends_at  shown as END DATE. Static for now (current drive); ECM_DRIVE_ENDS_AT
     *                   in .env overrides it.
     *  - max_per_house  shown as "Max N activities per house" and in the slide text. Static for
     *                   now; ECM_MAX_PER_HOUSE in .env overrides it (0: not shown).
     */
    'drive_ends_at' => env('ECM_DRIVE_ENDS_AT', '2026-12-09 23:59'),
    'max_per_house' => env('ECM_MAX_PER_HOUSE', 5),
];
