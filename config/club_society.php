<?php

return [

    /*
    | Whether an OT may nominate another OT of the house ("Nominate an OT"). Off: an
    | OT can only nominate themselves; the button, the dialog and the "Nominated by
    | Me" tab are hidden and the server refuses a request. Requests already sent can
    | still be answered.
    */
    'ot_peer_nominations' => (bool) env('CLUB_SOCIETY_OT_PEER_NOMINATIONS', false),

];
