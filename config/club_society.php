<?php

return [

    /*
    | Whether an OT may nominate another OT of the house ("Nominate an OT"). Off: an
    | OT can only nominate themselves; the button, the dialog and the "Nominated by
    | Me" tab are hidden and the server refuses a request. Requests already sent can
    | still be answered.
    */
    'ot_peer_nominations' => (bool) env('CLUB_SOCIETY_OT_PEER_NOMINATIONS', false),

    /*
    | Society Activities published (BRD v1.2 §15, "optional digest"). Off: every OT of
    | the course gets a bell when an activity is published. On: nothing at publish; once a
    | day (club-society:activity-digest, 18:00) each OT gets one bell for everything
    | published since.
    */
    'activity_digest' => (bool) env('CLUB_SOCIETY_ACTIVITY_DIGEST', false),

];
