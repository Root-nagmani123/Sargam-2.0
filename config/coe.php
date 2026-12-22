<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Inactivity screen-out (question paper screens)
    |--------------------------------------------------------------------------
    |
    | A screen that includes admin.coe.partials.idle_timeout with one of these
    | keys signs the user out after that many minutes without a mouse, key,
    | scroll or touch (any tab of the app counts as activity). A warning with a
    | countdown shows for the last `warn_seconds`. Minutes may be a fraction
    | (0.5 = 30 seconds); 0 or a key not listed = no screen-out on that screen.
    | See App\Support\COE\IdleTimeout and public/js/coe-idle-timeout.js.
    |
    */

    'idle_timeout' => [
        'warn_seconds' => (int) env('COE_IDLE_WARN_SECONDS', 30),

        'screens' => [
            // Faculty → My Question Paper (list; View Original / Translated open on it).
            'faculty_question_paper' => (float) env('COE_IDLE_FACULTY_QUESTION_PAPER', 15),
            // Faculty → Add Question Paper (editor).
            'faculty_add_question_paper' => (float) env('COE_IDLE_FACULTY_ADD_QUESTION_PAPER', 15),
            // Faculty → Edit & Self-Translate (editor).
            'faculty_self_translate' => (float) env('COE_IDLE_FACULTY_SELF_TRANSLATE', 15),
            // Faculty → Edit Translated Paper (editor).
            'faculty_edit_translation' => (float) env('COE_IDLE_FACULTY_EDIT_TRANSLATION', 15),
            // Faculty → Create Paper Sets.
            'faculty_paper_sets' => (float) env('COE_IDLE_FACULTY_PAPER_SETS', 15),

            // Rajbhasha → My Question Paper (list; View Original / Translated open on it).
            'rajbhasha_question_paper' => (float) env('COE_IDLE_RAJBHASHA_QUESTION_PAPER', 15),
            // Rajbhasha → Translate Question Paper (editor).
            'rajbhasha_translate' => (float) env('COE_IDLE_RAJBHASHA_TRANSLATE', 15),

            // COE → Question Paper (list; View Original / Translated, Unfreeze open on it).
            'coe_question_paper' => (float) env('COE_IDLE_COE_QUESTION_PAPER', 15),
        ],
    ],

];
