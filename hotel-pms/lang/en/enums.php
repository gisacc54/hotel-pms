<?php

/*
| Labels for enum values (App\Enums\* and the status maps in StatusBadge.jsx), used in PHP via
| Enum::label() and in React as t('enums.<map>.<value>'). Sent to the browser.
*/

return [

    'role' => [
        'admin' => 'Admin',
        'manager' => 'Manager',
        'receptionist' => 'Receptionist',
        'housekeeping' => 'Housekeeping',
        'accountant' => 'Accountant',
    ],

    'user_status' => [
        'active' => 'Active',
        'invited' => 'Password not set',
        'inactive' => 'Deactivated',
    ],

    'active' => [
        'true' => 'Active',
        'false' => 'Inactive',
    ],

    'booking_status' => [
        'confirmed' => 'Confirmed',
        'checked_in' => 'Checked in',
        'checked_out' => 'Checked out',
        'cancelled' => 'Cancelled',
        'no_show' => 'No-show',
    ],

    'payment_status' => [
        'unpaid' => 'Unpaid',
        'deposit_paid' => 'Deposit paid',
        'partly_paid' => 'Partly paid',
        'paid' => 'Paid',
        'prepaid_via_ota' => 'Prepaid via OTA',
        'refunded' => 'Refunded',
    ],

    'room_status' => [
        'clean' => 'Clean',
        'dirty' => 'Dirty',
        'inspected' => 'Inspected',
        'out_of_order' => 'Out of order',
    ],

    'sync_status' => [
        'pending' => 'Pending',
        'sent' => 'Sent',
        'failed' => 'Failed',
    ],

    'booking_source' => [
        'walk_in' => 'Walk-in',
        'phone' => 'Phone',
        'email' => 'Email',
        'whatsapp' => 'WhatsApp',
        'ota' => 'OTA',
    ],

    'payment_collect' => [
        'hotel' => 'Hotel collects',
        'ota' => 'OTA collects (prepaid)',
    ],

    'document_type' => [
        'passport' => 'Passport',
        'national_id' => 'National ID',
        'driving_licence' => 'Driving licence',
        'residence_permit' => 'Residence permit',
        'other' => 'Other document',
    ],

    'meal_plan' => [
        'room_only' => 'Room only',
        'breakfast' => 'Bed & breakfast',
        'half_board' => 'Half board',
        'full_board' => 'Full board',
        'all_inclusive' => 'All inclusive',
    ],

    'pricing_mode' => [
        'per_room' => 'One price per room',
        'per_occupancy' => 'Price by number of adults',
    ],

    'adjustment_type' => [
        'percent' => 'Percent',
        'amount' => 'Amount',
    ],

    'cancellation_fee' => [
        'first_night' => 'First night',
        'percent' => 'Percentage of the stay',
        'fixed' => 'Fixed amount',
    ],

    'tax_calculation' => [
        'percent' => 'Percentage',
        'fixed' => 'Fixed amount',
    ],

    'tax_basis' => [
        'per_night' => 'Per room per night',
        'per_stay' => 'Per stay',
        'per_person_night' => 'Per person per night',
        'per_person_stay' => 'Per person per stay',
    ],

    'extra_pricing' => [
        'per_stay' => 'Per stay',
        'per_night' => 'Per night',
        'per_person' => 'Per person',
        'per_person_night' => 'Per person per night',
    ],

    'payment_kind' => [
        'payment' => 'Payment',
        'refund' => 'Refund',
        'reversal' => 'Reversal',
    ],

    'folio_line_type' => [
        'extra' => 'Extra',
        'discount' => 'Discount',
    ],

    'invoice_type' => [
        'invoice' => 'Invoice',
        'credit_note' => 'Credit note',
    ],

    'ota_payout_kind' => [
        'payout' => 'Payout',
        'reversal' => 'Reversal',
    ],

    'payment_method_type' => [
        'cash' => 'Cash',
        'card' => 'Card',
        'mobile_money' => 'Mobile money',
        'bank_transfer' => 'Bank transfer',
        'other' => 'Other',
    ],

    'rate_field' => [
        'price' => 'Price',
        'min_stay' => 'Minimum stay',
        'max_stay' => 'Maximum stay',
        'closed_to_arrival' => 'Closed to arrival',
        'closed_to_departure' => 'Closed to departure',
        'stop_sell' => 'Stop sell',
    ],

    'bulk_operation' => [
        'set' => 'Set to',
        'increase_percent' => 'Increase by %',
        'decrease_percent' => 'Decrease by %',
        'increase_amount' => 'Increase by amount',
        'decrease_amount' => 'Decrease by amount',
        'clear' => 'Back to the normal rules',
    ],

    'block_status' => [
        'active' => 'Blocked',
        'released' => 'Released',
    ],

    // Permission values contain a dot ("room_types.manage"), so they nest one level deeper.
    'permission' => [
        'hotel_settings' => ['manage' => 'Manage hotel settings'],
        'users' => ['manage' => 'Manage staff users'],
        'taxes' => ['manage' => 'Manage taxes'],
        'channex' => ['manage' => 'Manage the Channex connection'],
        'room_types' => ['manage' => 'Manage room types'],
        'rooms' => ['manage' => 'Manage rooms'],
        'rate_plans' => ['manage' => 'Manage rate plans'],
        'rates' => ['manage' => 'Change prices and restrictions'],
        'calendar' => ['view' => 'View the calendar'],
        'bookings' => [
            'view' => 'See bookings and guests',
            'manage' => 'Create and modify bookings',
            'cancel' => 'Cancel bookings',
            'cancel_without_reason' => 'Cancel bookings without giving a reason',
        ],
        'front_desk' => [
            'check_in_out' => 'Check guests in and out',
            'check_out_with_balance' => 'Check out with an unpaid balance',
            'override_room_status' => 'Check in to a room that is not ready',
        ],
        'guests' => [
            'view_id_documents' => 'See guest ID document numbers',
            'merge' => 'Merge duplicate guest profiles',
        ],
        'payments' => [
            'record' => 'Record payments',
            'reverse' => 'Reverse payments',
            'refund' => 'Give refunds',
        ],
        'discounts' => [
            'give' => 'Give discounts',
            'give_above_limit' => 'Give discounts above the limit',
        ],
        'housekeeping' => ['update_room_status' => 'Update room status'],
        'reports' => [
            'view' => 'View reports',
            'view_daily_lists' => 'View daily lists',
        ],
        'activity_log' => ['view' => 'View the activity log'],
    ],

];
