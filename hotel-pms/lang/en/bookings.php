<?php

/*
| Bookings (FR-4.x): server messages. Page text is in ui.php ("bookings").
*/

return [

    'errors' => [
        'no_availability' => 'No :type left on: :dates.',
        'rate_plan' => 'Choose an active rate plan of this room type.',
        'arrival_past' => 'The arrival cannot be before today.',
        'horizon' => 'Bookings can only be made up to two years ahead.',
        'no_email' => 'The guest has no email address.',
        'ota_confirmation' => 'The OTA sends the confirmation for this booking.',
        'ota_read_only' => 'This booking came from an OTA: its dates, rooms and prices can only be changed on the OTA.',
        'ota_cancel' => 'This booking came from an OTA: cancel it on the OTA and the cancellation will arrive here.',
        'not_confirmed' => 'Not possible for a booking that is :status.',
        'no_show_early' => 'A booking can be marked no-show from its arrival date (:date).',
        'check_in_early' => 'Check-in opens on the arrival date (:date). Change the booking for an early arrival.',
        'check_in_late' => 'The departure date has passed: change the booking or mark it as a no-show.',
        'id_required' => 'Record the guest\'s passport or ID and confirm you checked the original.',
        'room_required' => 'Choose a room.',
        'room_not_ready' => 'Room :room is :status. A manager can override this.',
        'room_not_free' => 'This room was just taken. Choose another room.',
        'room_taken' => 'Room :room is not free for these nights.',
        'same_room' => 'The guest is already in this room.',
        'room_cancelled' => 'This room was removed from the booking.',
        'stay_over' => 'This stay has ended.',
        'extend_after' => 'Choose a departure after :date.',
        'balance_due' => ':amount is still owed. Take the payment first, or ask a manager to check the guest out with a balance.',
        'balance_confirm' => ':amount is still owed. Confirm the check-out with an unpaid balance to continue.',
    ],

    'warnings' => [
        'min_stay' => 'Minimum stay is :nights nights for this arrival.',
        'max_stay' => 'Maximum stay is :nights nights for this arrival.',
        'closed_to_arrival' => 'Closed to arrival on :date.',
        'closed_to_departure' => 'Closed to departure on :date.',
        'stop_sell' => 'Sales are stopped on: :dates.',
    ],

];
