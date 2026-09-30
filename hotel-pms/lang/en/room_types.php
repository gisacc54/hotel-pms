<?php

/*
| Room type rules (FR-2.2).
*/

return [

    'errors' => [
        'code_format' => 'Use capital letters, digits, - or _ only, starting with a letter or digit.',
        'mapped' => 'This room type is mapped to Channex. Unmap it there first, or deactivate it instead.',
        'has_rooms' => 'This room type has rooms. Move or delete them first, or deactivate the room type instead.',
        'has_rate_plans' => 'This room type has rate plans. Delete them first, or deactivate the room type instead.',
        'max_adults_below_options' => 'A rate plan has prices for up to :adults adults. Remove those prices first.',
    ],

];
