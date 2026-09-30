<?php

/*
| Rate plans (FR-2.4–2.9): server messages. Page text is in ui.php ("rate_plans").
*/

return [

    'errors' => [
        'parent' => 'Choose a rate plan of the same room type that has its own prices.',
        'parent_cannot_be_derived' => 'Other rate plans are based on this one, so it must keep its own prices.',
        'price_not_positive' => 'This would make a price zero or less (first on :night). Channex and the OTAs refuse such prices.',
        'mapped' => 'This rate plan is mapped to Channex. Unmap it there first, or deactivate it instead.',
        'has_derived' => 'Other rate plans are based on this one. Delete or change them first, or deactivate this plan.',
    ],

];
