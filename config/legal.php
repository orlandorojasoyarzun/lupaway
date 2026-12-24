<?php

return [

    /*
    |--------------------------------------------------------------------------
    | The legal pages
    |--------------------------------------------------------------------------
    |
    | Who answers for the data of the people (the name that the privacy policy and the terms show), where to write to
    | them, and the day that both pages were last changed. Change "updated" whenever the text of either page changes, so a
    | person can tell if it changed since they read it.
    |
    */

    'controller' => env('LEGAL_CONTROLLER_NAME') ?: 'LupaWay',

    'email' => env('LEGAL_EMAIL') ?: 'contacto@lupaway.net',

    'updated' => '2026-12-24',

];
