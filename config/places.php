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

    /*
    |--------------------------------------------------------------------------
    | The map of the form
    |--------------------------------------------------------------------------
    |
    | The tiles are asked for by the browser of the person to OpenStreetMap, which sees their address and the area
    | they look at, and nothing else of ours. Its terms ask for the attribution below and for moderate use; a site
    | with many visitors needs its own tile service. It starts over Araucanía and Los Lagos, where the first
    | places are.
    |
    */

    'map' => [
        'tiles' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
        'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        'center' => [-39.5, -72.5],
        'zoom' => 7,
        'max_zoom' => 19,
    ],

];
