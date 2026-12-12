<?php

return [
    'create' => [
        'title' => 'Suggest a place',
        'name' => 'Name of the place',
        'description' => 'Description',
        'type' => 'Type of place',
        'type_placeholder' => 'Choose a type',
        'services' => 'Services',
        'latitude' => 'Latitude',
        'longitude' => 'Longitude',
        'submit' => 'Send for review',
        'locate' => 'Use my location',
        'locating' => 'Looking for your location…',
        'located' => 'Done: we filled the latitude and the longitude with your location. You can correct them if needed.',
        'location_denied' => 'We could not use your location because the browser did not give permission. You can allow it in the settings of the site or type the coordinates by hand.',
        'location_unavailable' => 'We could not find your location. Try again outdoors or type the latitude and the longitude by hand.',
        'location_timeout' => 'Your location took too long to arrive. Try again or type the coordinates by hand.',
        'map_label' => 'Map to choose the location of the place',
        'map_hint' => 'Tap the map or drag the marker to choose where the place is. The latitude and the longitude fill in by themselves.',
        'map_marker' => 'Location of the place',
        'limit_reached' => 'You already have :max places waiting for review. Wait until we review one to suggest another.',
        'latitude_outside' => 'The latitude must be in Chile, between :min and :max. Check that it is not swapped with the longitude and that it has its sign.',
        'longitude_outside' => 'The longitude must be in Chile, between :min and :max. Check that it is not swapped with the latitude and that it has its sign.',
    ],
    'mine' => [
        'title' => 'My places',
        'empty' => 'You have not suggested any place yet.',
        'propose' => 'Propose a place',
        'submitted' => 'Thank you. We received your suggestion and a moderator will review it before it is published.',
    ],
];
