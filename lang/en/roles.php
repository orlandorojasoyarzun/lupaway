<?php

// Keyed by the value of each App\Enums\UserRole case.
return [
    'user' => 'Traveler',
    'moderator' => 'Moderator',
    'admin' => 'Administrator',

    // What each one can do, in a line, for whoever gives the role.
    'descriptions' => [
        'user' => 'Proposes and edits their own places.',
        'moderator' => 'Also reviews the places of other people: approves them, rejects them and sends them back to the queue.',
        'admin' => 'Also decides on their own places and manages the users and their roles.',
    ],
];
