<?php

/*
| Prices and restrictions per date (FR-2.8, FR-3.3, FR-3.4): server messages. Page text is in
| ui.php ("calendar").
*/

return [

    'errors' => [
        'horizon' => 'Only nights from :first to :last can be changed.',
        'derived_price' => '“:plan” is based on another rate plan: change that plan’s price instead.',
        'price_not_positive_night' => 'This would make a price zero or less on :night.',
        'max_below_min' => 'On :night, the maximum stay of “:plan” would be shorter than its minimum stay.',
        'too_many' => 'Change at most :max values at once. Choose fewer dates or rate plans.',
        'unknown_plan' => 'A rate plan was not found. Reload the page and try again.',
        'operation' => 'This change is not possible for this value.',
    ],

];
