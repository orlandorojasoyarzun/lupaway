<?php

// Keyed by the value of each App\Enums\RejectionReason case.
return [
    'duplicate' => 'It already exists on LupaWay',
    'wrong_location' => 'The location does not match the place described',
    'not_suitable' => 'It is not suitable for motorhomes, campers or vans',
    'private_property' => 'It is private property that does not allow visitors',
    'closed' => 'The place is closed or no longer exists',
    'insufficient_info' => 'The information is not enough or not clear',
    'inappropriate_content' => 'Inappropriate or promotional content, or spam',
    'not_allowed' => 'It is forbidden by regulation, for example a protected area',
    'other' => 'Other reason',
];
