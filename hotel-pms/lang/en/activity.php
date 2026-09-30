<?php

/*
| Activity log labels (FR-1.7). The log stores event keys (e.g. "room_type.updated"); these are
| their human labels. Every event the code writes must have a label here (TranslationKeysTest).
*/

return [

    'events' => [
        'auth' => [
            'login' => 'Logged in',
            'logout' => 'Logged out',
            'logout_forced' => 'Logged out (account deactivated)',
            'login_failed' => 'Failed login attempt',
            'session_timed_out' => 'Logged out after inactivity',
            'password_reset_requested' => 'Password reset link requested',
            'password_reset' => 'Password reset from email link',
            'password_changed' => 'Password changed',
            'invitation_sent' => 'Invitation sent',
            'invitation_accepted' => 'Invitation accepted',
        ],
        'hotel' => [
            'created' => 'Hotel created',
            'updated' => 'Hotel settings changed',
            'deleted' => 'Hotel deleted',
        ],
        'user' => [
            'created' => 'Staff account created',
            'updated' => 'Staff account changed',
            'deleted' => 'Staff account deleted',
        ],
        'room_type' => [
            'created' => 'Room type created',
            'updated' => 'Room type changed',
            'deleted' => 'Room type deleted',
        ],
        'room' => [
            'created' => 'Room created',
            'updated' => 'Room changed',
            'deleted' => 'Room deleted',
        ],
        'room_block' => [
            'created' => 'Rooms blocked',
            'updated' => 'Room block changed',
            'deleted' => 'Room block deleted',
            'released' => 'Room block released',
        ],
        'rate_plan' => [
            'created' => 'Rate plan created',
            'updated' => 'Rate plan changed',
            'deleted' => 'Rate plan deleted',
            'occupancy_updated' => 'Prices by number of adults changed',
        ],
        'rate_season' => [
            'created' => 'Season created',
            'updated' => 'Season changed',
            'deleted' => 'Season deleted',
            'prices_updated' => 'Season prices changed',
        ],
        'rates' => [
            'updated' => 'Prices or restrictions changed in the calendar',
            'bulk_updated' => 'Prices or restrictions changed by bulk update',
        ],
        'cancellation_policy' => [
            'created' => 'Cancellation policy created',
            'updated' => 'Cancellation policy changed',
            'deleted' => 'Cancellation policy deleted',
        ],
        'tax' => [
            'created' => 'Tax created',
            'updated' => 'Tax changed',
            'deleted' => 'Tax deleted',
        ],
        'extra' => [
            'created' => 'Extra created',
            'updated' => 'Extra changed',
            'deleted' => 'Extra deleted',
        ],
        'payment_method' => [
            'created' => 'Payment method created',
            'updated' => 'Payment method changed',
            'deleted' => 'Payment method deleted',
        ],
    ],

    'subjects' => [
        'hotel' => 'Hotel',
        'user' => 'Staff account',
        'room_type' => 'Room type',
        'room' => 'Room',
        'room_block' => 'Room block',
        'rate_plan' => 'Rate plan',
        'rate_season' => 'Season',
        'cancellation_policy' => 'Cancellation policy',
        'tax' => 'Tax',
        'extra' => 'Extra',
        'payment_method' => 'Payment method',
    ],

];
