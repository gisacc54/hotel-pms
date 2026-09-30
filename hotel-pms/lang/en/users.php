<?php

/*
| Staff account rules (FR-1.3, FR-1.4).
*/

return [

    'errors' => [
        'cannot_deactivate_self' => 'You cannot deactivate your own account.',
        'cannot_remove_own_admin' => 'You cannot remove your own Admin role.',
        'last_admin' => 'The hotel needs at least one active admin.',
        'inactive_no_link' => 'Reactivate the account before sending a password link.',
    ],

];
