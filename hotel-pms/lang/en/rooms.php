<?php

/*
| Rooms (FR-2.3): server messages. Page text is in ui.php ("rooms").
*/

return [

    'activity_label' => 'Room :number',

    'errors' => [
        'numbers_taken' => 'These room numbers already exist: :numbers.',
        'range_too_long' => 'Add at most :max rooms at a time.',
        'range_order' => 'The last number must be the same as or higher than the first.',
        'used' => 'This room has blocks or stays in its history. Deactivate it instead of deleting it.',
        'type_inactive' => 'Choose an active room type.',
        'number_format' => 'Use letters, digits, spaces, - or / (for example 101, A-12 or 2/4).',
    ],

];
