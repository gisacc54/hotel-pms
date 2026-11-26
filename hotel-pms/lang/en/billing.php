<?php

return [

    'lines' => [
        'room' => ':type · :plan',
        'room_numbered' => 'Room :number · :type · :plan',
        'cancellation_fee' => 'Cancellation fee',
        'no_show_fee' => 'No-show fee',
        'discount' => 'Discount',
        'discount_percent' => 'Discount (:percent%)',
        'moved_to' => 'Moved to bill :bill',
    ],

    'errors' => [
        'amount_positive' => 'Enter an amount above zero.',
        'currency' => 'Payments can be taken in the hotel currency or its second currency only.',
        'refund_payments_only' => 'Only a payment can be refunded.',
        'refund_too_much' => 'At most :amount can still be refunded on this payment.',
        'already_reversed' => 'This has already been reversed.',
        'reverse_reversal' => 'A reversal cannot be reversed.',
        'reverse_refunds_first' => 'This payment has refunds: reverse them first.',
        'line_reversed' => 'This charge has already been corrected.',
        'move_target' => 'Choose another bill of this booking.',
        'not_billable' => 'Charges cannot be added to a booking that is :status.',
        'discount_zero' => 'The discount comes to nothing: enter a larger value.',
        'discount_too_big' => 'Discounts cannot exceed the charges: at most :amount more.',
        'discount_limit' => 'You can discount a bill by up to :percent% (:amount in total). Ask a manager for more.',
        'invoice_in_force' => 'Invoice :number is still in force for this bill. Issue a credit note for it first.',
        'nothing_to_invoice' => 'This bill has no charges to invoice.',
        'credit_credit_note' => 'A credit note cannot be credited.',
        'already_credited' => 'Invoice :number has already been credited.',
        'not_ota_collected' => 'Payouts are recorded only for bookings the OTA collected.',
    ],

];
