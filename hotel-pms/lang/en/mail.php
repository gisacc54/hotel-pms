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

];
