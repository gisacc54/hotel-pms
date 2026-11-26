<?php

return [

    'invitation' => [
        'subject' => 'Your staff account at :hotel',
        'greeting' => 'Hello :name,',
        'intro' => 'A staff account was created for you at :hotel in :app. Choose your password to get started.',
        'action' => 'Choose my password',
        'expiry' => 'This link is valid for :hours hours.',
        'ignore' => 'If you were not expecting this invitation, you can ignore this email.',
    ],

    'booking_confirmation' => [
        'subject' => 'Your booking at :hotel (:number)',
        'greeting' => 'Hello :name,',
        'intro' => 'Thank you for booking with :hotel. Here are the details of your stay.',
        'number' => 'Booking number: :number',
        'dates' => 'Arrival :arrival (from :check_in) · Departure :departure (until :check_out)',
        'room' => ':type — :plan · :adults adults, :children children',
        'total' => 'Total for the rooms: :amount',
        'outro' => 'If you need to change or cancel your booking, reply to this email or call us.',
        'salutation' => 'See you soon, :hotel',
    ],

    'billing' => [
        'greeting' => 'Hello :name,',
        'attached' => 'The document is attached as a PDF.',
        'salutation' => 'Kind regards, :hotel',
        'invoice' => [
            'subject' => 'Invoice :number from :hotel',
            'intro' => 'Please find invoice :number for :amount.',
        ],
        'credit_note' => [
            'subject' => 'Credit note :number from :hotel',
            'intro' => 'Please find credit note :number for :amount.',
        ],
        'receipt' => [
            'subject' => 'Receipt :number from :hotel',
            'intro' => 'Thank you for your payment of :amount for booking :number.',
        ],
        'refund' => [
            'subject' => 'Refund receipt :number from :hotel',
            'intro' => 'We have refunded :amount for booking :number.',
        ],
    ],

];
