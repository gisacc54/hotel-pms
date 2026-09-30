<?php

/*
| Room blocks (FR-3.5): server messages. Page text is in ui.php ("room_blocks").
*/

return [

    'activity_label' => ':reason (:from – :to)',

    'errors' => [
        'overlap' => 'Already blocked or occupied on some of these nights: :rooms.',
        'overlap_generic' => 'A room is already blocked or occupied on some of these nights.',
        'rooms_inactive' => 'Only active rooms can be blocked.',
        'past' => 'A block cannot start before today (:today).',
        'horizon' => 'A block can end at the latest on :last.',
        'already_released' => 'This block was already released.',
    ],

];
