<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Where a place can be
    |--------------------------------------------------------------------------
    |
    | A rectangle around Chile, from Arica to Cape Horn and from the Pacific to the Andes, as degrees of
    | latitude and longitude. It is not the border: a point of Argentina next to it may still go in, and a
    | moderator sees every place before it is published. Easter Island and the Antarctic claim are left out
    | on purpose. The rectangle does not cross the 180th meridian, which nothing in Chile needs.
    |
    */

    'bounds' => [
        'south' => -56.0,
        'north' => -17.5,
        'west' => -76.0,
        'east' => -66.0,
    ],

];
